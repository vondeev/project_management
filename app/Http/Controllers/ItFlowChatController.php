<?php

namespace App\Http\Controllers;

use App\Events\ChatMessageSent;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ItFlowChatController extends Controller
{
    public function index(): View
    {
        return app(ItFlowBoardController::class)(request());
    }

    public function users(Request $request): JsonResponse
    {
        $workspace = $this->workspace($request);
        $query = trim((string) $request->query('q', ''));
        if (mb_strlen($query) < 2) {
            return response()->json(['users' => []]);
        }

        return response()->json(['users' => User::query()->where('is_active', true)
            ->whereIn('id', DB::table('workspace_memberships')->where('workspace', $workspace)->select('user_id'))
            ->whereKeyNot($request->user()->id)
            ->where(fn ($builder) => $builder->where('name', 'like', '%'.$query.'%')->orWhere('nip', 'like', '%'.$query.'%'))
            ->orderBy('name')->limit(20)->get(['id', 'name', 'nip'])]);
    }

    public function privateRoom(Request $request, User $user): JsonResponse
    {
        $workspace = $this->workspace($request);
        abort_unless($user->is_active && $user->id !== $request->user()->id && $user->belongsToWorkspace($workspace), 404);
        $ids = [$user->id, $request->user()->id];
        sort($ids);
        $key = ($workspace === 'it' ? '' : $workspace.':').'private:'.$ids[0].':'.$ids[1];
        $room = DB::table('chat_rooms')->where('workspace', $workspace)->where('room_key', $key)->first();
        if (! $room) {
            DB::table('chat_rooms')->insertOrIgnore([
                'workspace' => $workspace, 'room_key' => $key, 'user_low_id' => $ids[0],
                'user_high_id' => $ids[1], 'created_at' => now(), 'updated_at' => now(),
            ]);
            $room = DB::table('chat_rooms')->where('workspace', $workspace)->where('room_key', $key)->first();
        }

        return response()->json(['room' => $room->id]);
    }

    private function workspace(Request $request): string
    {
        $workspace = $request->attributes->get('itflow_workspace', 'it');
        abort_unless(in_array($workspace, ['it', 'finance'], true) && $request->user()?->is_active
            && $request->user()->belongsToWorkspace($workspace), 403);

        return $workspace;
    }

    private function generalRoom(string $workspace): object
    {
        $key = $workspace === 'it' ? 'general' : $workspace.':general';
        DB::table('chat_rooms')->insertOrIgnore(['workspace' => $workspace, 'room_key' => $key, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('chat_rooms')->where('workspace', $workspace)->where('room_key', $key)->first();
    }

    private function allowedRoom(Request $request, int $room): object
    {
        $workspace = $this->workspace($request);
        $item = DB::table('chat_rooms')->where('id', $room)->where('workspace', $workspace)->first();
        abort_unless($item, 404);
        abort_unless($item->room_key === ($workspace === 'it' ? 'general' : $workspace.':general')
            || in_array($request->user()->id, [$item->user_low_id, $item->user_high_id])
                && User::query()->whereKey($item->user_low_id === $request->user()->id ? $item->user_high_id : $item->user_low_id)
                    ->where('is_active', true)->whereIn('id', DB::table('workspace_memberships')->where('workspace', $workspace)->select('user_id'))->exists(), 403);

        return $item;
    }

    public function rooms(Request $request): JsonResponse
    {
        $workspace = $this->workspace($request);
        $general = $this->generalRoom($workspace);
        $members = DB::table('workspace_memberships')->where('workspace', $workspace)->select('user_id');
        $active = User::query()->where('is_active', true)->select('id');
        $rooms = DB::table('chat_rooms')->where('workspace', $workspace)
            ->where(fn ($query) => $query->where('id', $general->id)
                ->orWhere(fn ($query) => $query->where(fn ($query) => $query->where('user_low_id', $request->user()->id)
                    ->orWhere('user_high_id', $request->user()->id))
                    ->whereIn('user_low_id', $members)->whereIn('user_high_id', $members)
                    ->whereIn('user_low_id', $active)->whereIn('user_high_id', $active)))
            ->orderBy('id')->get();
        $participants = User::query()->whereIn('id', $rooms->flatMap(fn ($room) => [$room->user_low_id, $room->user_high_id])->filter()->unique())
            ->get(['id', 'name'])->keyBy('id');
        $items = $rooms->map(function ($room) use ($request, $participants) {
            $other = $room->user_low_id === null ? null : $participants->get($room->user_low_id === $request->user()->id ? $room->user_high_id : $room->user_low_id);
            $state = DB::table('chat_read_states')->where('room_id', $room->id)->where('user_id', $request->user()->id)->first();

            return [
                'id' => $room->id, 'name' => $other?->name ?? ($room->workspace === 'it' ? 'IT General' : 'Finance General'), 'general' => $room->user_low_id === null,
                'muted' => (bool) ($state?->muted ?? false),
                'unread' => DB::table('chat_messages')->where('room_id', $room->id)->where('id', '>', $state?->last_read_id ?? 0)
                    ->where('user_id', '!=', $request->user()->id)->count(),
            ];
        });

        return response()->json(['rooms' => $items, 'unread' => $items->sum('unread')]);
    }

    public function messages(Request $request, int $room): JsonResponse
    {
        $this->allowedRoom($request, $room);
        $data = $request->validate(['before' => ['sometimes', 'integer', 'min:1'], 'after' => ['sometimes', 'integer', 'min:0']]);
        abort_if(isset($data['before'], $data['after']), 422);
        $query = DB::table('chat_messages')->join('users', 'users.id', '=', 'chat_messages.user_id')
            ->where('room_id', $room)->select('chat_messages.id', 'chat_messages.room_id', 'chat_messages.user_id',
                'users.name as sender', 'chat_messages.body', 'chat_messages.is_encrypted', 'chat_messages.created_at');
        if (isset($data['after'])) {
            $messages = $query->where('chat_messages.id', '>', $data['after'])->orderBy('chat_messages.id')->limit(100)->get();
        } else {
            $messages = $query->when(isset($data['before']), fn ($builder) => $builder->where('chat_messages.id', '<', $data['before']))
                ->orderByDesc('chat_messages.id')->limit(30)->get()->reverse()->values();
        }
        $messages->transform(function ($message) {
            $message->body = $message->is_encrypted ? Crypt::decryptString($message->body) : $message->body;
            unset($message->is_encrypted);

            return $message;
        });

        return response()->json(['messages' => $messages, 'has_more' => ! isset($data['after']) && $messages->count() === 30]);
    }

    public function send(Request $request, int $room): JsonResponse
    {
        $item = $this->allowedRoom($request, $room);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        $body = trim($data['body']);
        abort_if($body === '', 422, 'Pesan tidak boleh kosong.');
        $id = DB::table('chat_messages')->insertGetId(['room_id' => $room, 'user_id' => $request->user()->id,
            'body' => Crypt::encryptString($body), 'is_encrypted' => true, 'created_at' => now(), 'updated_at' => now()]);
        $message = ['id' => $id, 'room_id' => $room, 'user_id' => $request->user()->id,
            'sender' => $request->user()->name, 'body' => $body, 'created_at' => now()->toDateTimeString()];
        try {
            broadcast(new ChatMessageSent($id, $room, $request->user()->id, array_values(array_filter([$item->user_low_id, $item->user_high_id])), $item->user_low_id === null, $item->workspace));
        } catch (\Throwable $error) {
            report($error); // The saved message is recovered on reconnect even if broadcasting is unavailable.
        }

        return response()->json(['message' => $message], 201);
    }

    public function read(Request $request, int $room): JsonResponse
    {
        $this->allowedRoom($request, $room);
        $data = $request->validate(['last_read_id' => ['required', 'integer', 'min:0']]);
        $last = DB::table('chat_messages')->where('room_id', $room)->where('id', '<=', $data['last_read_id'])->max('id') ?? 0;
        DB::table('chat_read_states')->insertOrIgnore(['room_id' => $room, 'user_id' => $request->user()->id, 'last_read_id' => 0]);
        DB::table('chat_read_states')->where('room_id', $room)->where('user_id', $request->user()->id)
            ->where('last_read_id', '<', $last)->update(['last_read_id' => $last]);

        return response()->json(['last_read_id' => $last]);
    }

    public function mute(Request $request, int $room): JsonResponse
    {
        $this->allowedRoom($request, $room);
        $data = $request->validate(['muted' => ['required', 'boolean']]);
        DB::table('chat_read_states')->insertOrIgnore(['room_id' => $room, 'user_id' => $request->user()->id, 'last_read_id' => 0]);
        DB::table('chat_read_states')->where('room_id', $room)->where('user_id', $request->user()->id)->update(['muted' => $data['muted']]);

        return response()->json(['muted' => (bool) $data['muted']]);
    }
}
