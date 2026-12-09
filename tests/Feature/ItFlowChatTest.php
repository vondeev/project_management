<?php

namespace Tests\Feature;

use App\Events\ChatMessageSent;
use App\Http\Controllers\ItFlowChatController;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ItFlowChatTest extends TestCase
{
    use DatabaseMigrations;

    private function member(string $nip, string $role): User
    {
        $user = User::create(['nip' => $nip, 'name' => $nip, 'role' => $role, 'password' => 'password123', 'is_active' => true]);
        DB::table('workspace_memberships')->insertOrIgnore(['user_id' => $user->id, 'workspace' => 'it']);

        return $user;
    }

    private function financeChatRoutes(): void
    {
        Route::middleware(['web', 'auth', 'active', 'itflow.workspace:finance'])->prefix('chat-test/finance')->group(function (): void {
            Route::get('users', [ItFlowChatController::class, 'users']);
            Route::get('rooms', [ItFlowChatController::class, 'rooms']);
            Route::post('private/{user}', [ItFlowChatController::class, 'privateRoom']);
            Route::get('rooms/{room}/messages', [ItFlowChatController::class, 'messages']);
            Route::post('rooms/{room}/messages', [ItFlowChatController::class, 'send']);
            Route::post('rooms/{room}/read', [ItFlowChatController::class, 'read']);
            Route::patch('rooms/{room}/mute', [ItFlowChatController::class, 'mute']);
        });
    }

    public function test_chat_rooms_users_and_channels_are_isolated_by_workspace(): void
    {
        $this->financeChatRoutes();
        $developer = $this->member('0000001201', 'developer');
        $both = $this->member('0000001202', 'developer');
        $finance = $this->member('0000001203', 'developer');
        $itOnly = $this->member('0000001204', 'developer');
        DB::table('workspace_memberships')->insert([
            ['user_id' => $developer->id, 'workspace' => 'finance'],
            ['user_id' => $both->id, 'workspace' => 'finance'],
            ['user_id' => $finance->id, 'workspace' => 'finance'],
        ]);
        DB::table('workspace_memberships')->where('user_id', $finance->id)->where('workspace', 'it')->delete();

        $itGeneral = $this->actingAs($developer)->getJson('/chat/api/rooms')->assertOk()->json('rooms.0.id');
        $financeGeneral = $this->getJson('/chat-test/finance/rooms')->assertOk()->json('rooms.0.id');
        $this->assertNotSame($itGeneral, $financeGeneral);
        $this->assertSame('general', DB::table('chat_rooms')->find($itGeneral)->room_key);
        $this->assertSame('finance', DB::table('chat_rooms')->find($financeGeneral)->workspace);
        $this->getJson('/chat-test/finance/users?q=0000001204')->assertJsonCount(0, 'users');
        $this->getJson('/chat-test/finance/users?q=0000001203')->assertJsonCount(1, 'users');
        $this->postJson('/chat-test/finance/private/'.$itOnly->id)->assertNotFound();
        $this->postJson('/chat/api/private/'.$finance->id)->assertNotFound();

        $itPrivate = $this->postJson('/chat/api/private/'.$both->id)->assertOk()->json('room');
        $financePrivate = $this->postJson('/chat-test/finance/private/'.$both->id)->assertOk()->json('room');
        $this->assertNotSame($itPrivate, $financePrivate);
        $this->assertSame('private:'.$developer->id.':'.$both->id, DB::table('chat_rooms')->find($itPrivate)->room_key);
        $this->getJson('/chat-test/finance/rooms')->assertJsonCount(2, 'rooms');
        $this->getJson('/chat/api/rooms')->assertJsonCount(2, 'rooms');
        $this->getJson("/chat-test/finance/rooms/$itPrivate/messages")->assertNotFound();
        $this->getJson("/chat/api/rooms/$financePrivate/messages")->assertNotFound();
        $this->postJson("/chat-test/finance/rooms/$itPrivate/messages", ['body' => 'blocked'])->assertNotFound();
        $this->postJson("/chat/api/rooms/$financePrivate/read", ['last_read_id' => 1])->assertNotFound();
        $this->patchJson("/chat/api/rooms/$financePrivate/mute", ['muted' => true])->assertNotFound();

        $sent = $this->postJson("/chat-test/finance/rooms/$financePrivate/messages", ['body' => 'Finance'])->assertCreated()->json('message');
        $this->actingAs($both)->getJson("/chat-test/finance/rooms/$financePrivate/messages")->assertJsonPath('messages.0.body', 'Finance');
        $this->actingAs($finance)->getJson("/chat-test/finance/rooms/$financePrivate/messages")->assertForbidden();
        $this->actingAs($itOnly)->getJson('/chat-test/finance/rooms')->assertForbidden();

        $financeEvent = new ChatMessageSent($sent['id'], $financePrivate, $developer->id, [$developer->id, $both->id], false, 'finance');
        $this->assertSame(['private-itflow.chat.finance.user.'.$developer->id, 'private-itflow.chat.finance.user.'.$both->id],
            array_map(fn ($channel) => $channel->name, $financeEvent->broadcastOn()));
        $this->assertSame('private-itflow.chat.finance.general', (new ChatMessageSent(1, $financeGeneral, $developer->id, [], true, 'finance'))->broadcastOn()[0]->name);

        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.app_id' => 'chat-test',
            'broadcasting.connections.reverb.key' => 'chat-test-key', 'broadcasting.connections.reverb.secret' => 'chat-test-secret']);
        require base_path('routes/channels.php');
        $this->post('/broadcasting/auth', ['channel_name' => 'private-itflow.chat.finance.general', 'socket_id' => '1.2'])->assertForbidden();
        $this->assertTrue($developer->belongsToWorkspace('finance'));
        $this->assertContains('itflow.chat.finance.general', Broadcast::getChannels()->keys()->all());
        $this->actingAs($developer)->post('/broadcasting/auth', ['channel_name' => 'private-itflow.chat.finance.general', 'socket_id' => '1.2'])->assertOk();
        $this->post('/broadcasting/auth', ['channel_name' => 'private-itflow.chat.general', 'socket_id' => '1.2'])->assertOk();
        $this->actingAs($finance)->post('/broadcasting/auth', ['channel_name' => 'private-itflow.chat.general', 'socket_id' => '1.2'])->assertForbidden();
        $this->post('/broadcasting/auth', ['channel_name' => 'private-itflow.chat.finance.user.'.$developer->id, 'socket_id' => '1.2'])->assertForbidden();

        DB::table('chat_read_states')->delete();
        DB::table('chat_messages')->delete();
        DB::table('chat_rooms')->delete();
        User::query()->whereIn('id', [$developer->id, $both->id, $finance->id, $itOnly->id])->delete();
    }

    public function test_private_chat_is_shared_by_pair_and_inaccessible_to_third_user(): void
    {
        $first = $this->member('0000001001', 'manager_it');
        $second = $this->member('0000001002', 'it_staff');
        $third = $this->member('0000001003', 'atl');
        $room = $this->actingAs($first)->postJson('/chat/api/private/'.$second->id)->assertOk()->json('room');
        $this->actingAs($second)->postJson('/chat/api/private/'.$first->id)->assertJsonPath('room', $room);
        $this->assertDatabaseCount('chat_rooms', 1);
        $sent = $this->actingAs($first)->postJson("/chat/api/rooms/$room/messages", ['body' => 'Halo Staff'])->assertCreated()->json('message');
        $stored = DB::table('chat_messages')->find($sent['id']);
        $this->assertNotSame('Halo Staff', $stored->body);
        $this->assertSame('Halo Staff', Crypt::decryptString($stored->body));
        $this->assertSame(1, $stored->is_encrypted);
        $event = new ChatMessageSent($sent['id'], $room, $first->id, [$first->id, $second->id], false);
        $this->assertSame(['id' => $sent['id'], 'room_id' => $room, 'user_id' => $first->id], $event->broadcastWith());
        $this->actingAs($second)->getJson("/chat/api/rooms/$room/messages")->assertJsonPath('messages.0.body', 'Halo Staff');
        $this->getJson('/chat/api/rooms')->assertJsonPath('unread', 1);
        $this->postJson("/chat/api/rooms/$room/read", ['last_read_id' => $sent['id']])->assertOk();
        $this->getJson('/chat/api/rooms')->assertJsonPath('unread', 0);
        $this->actingAs($third)->getJson("/chat/api/rooms/$room/messages")->assertForbidden();
        $this->assertSame('Halo Staff', Crypt::decryptString(DB::table('chat_messages')->find($sent['id'])->body));
        $this->getJson("/chat/api/rooms/$room/messages?after=0")->assertForbidden();
        $this->postJson("/chat/api/rooms/$room/messages", ['body' => 'Tidak boleh'])->assertForbidden();
        $this->postJson("/chat/api/rooms/$room/read", ['last_read_id' => $sent['id']])->assertForbidden();
        $this->patchJson("/chat/api/rooms/$room/mute", ['muted' => true])->assertForbidden();
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.app_id' => 'chat-test',
            'broadcasting.connections.reverb.key' => 'chat-test-key', 'broadcasting.connections.reverb.secret' => 'chat-test-secret']);
        $this->post('/broadcasting/auth', ['channel_name' => 'private-itflow.chat.user.'.$first->id, 'socket_id' => '1.2'])->assertForbidden();
    }

    public function test_general_chat_pagination_and_inactive_user_rejected(): void
    {
        $first = $this->member('0000001004', 'tl');
        $second = $this->member('0000001005', 'it_staff');
        $general = $this->actingAs($first)->getJson('/chat/api/rooms')->assertOk()->json('rooms.0.id');
        for ($i = 0; $i < 32; $i++) {
            DB::table('chat_messages')->insert(['room_id' => $general, 'user_id' => $first->id, 'body' => "Pesan $i", 'created_at' => now(), 'updated_at' => now()]);
        }
        $newest = $this->actingAs($second)->getJson("/chat/api/rooms/$general/messages")->assertOk()->json();
        $this->assertCount(30, $newest['messages']);
        $older = $this->getJson("/chat/api/rooms/$general/messages?before=".$newest['messages'][0]['id'])->assertOk()->json('messages');
        $this->assertCount(2, $older);
        $this->getJson('/chat/api/rooms')->assertJsonPath('unread', 32);
        $this->postJson("/chat/api/rooms/$general/read", ['last_read_id' => $newest['messages'][29]['id']])->assertOk();
        $this->getJson('/chat/api/rooms')->assertJsonPath('unread', 0);
        $second->update(['is_active' => false]);
        $this->actingAs($second)->getJson('/chat/api/rooms')->assertRedirect('/login');
    }

    public function test_chat_ui_is_hidden_without_deleting_chat_data(): void
    {
        foreach (['manager_it', 'atl', 'tl', 'it_staff'] as $index => $role) {
            $user = $this->member('000000110'.($index + 1), $role);
            $this->actingAs($user)->get('/chat')->assertRedirect('/board');
            $this->get('/board')->assertOk()
                ->assertDontSee('id="navChatBtn"', false)->assertDontSee('id="itflowChat"', false)
                ->assertDontSee('itflow/chat.js')->assertDontSee('itflow-chat.js');
        }
    }

    public function test_legacy_messages_are_readable_and_backfill_is_resumable(): void
    {
        $user = $this->member('0000001110', 'atl');
        $room = $this->actingAs($user)->getJson('/chat/api/rooms')->json('rooms.0.id');
        $id = DB::table('chat_messages')->insertGetId(['room_id' => $room, 'user_id' => $user->id,
            'body' => 'Pesan lama', 'created_at' => now(), 'updated_at' => now()]);
        $this->getJson("/chat/api/rooms/$room/messages")->assertJsonPath('messages.0.body', 'Pesan lama');
        $this->artisan('itflow:encrypt-chat --batch=1')->assertSuccessful();
        $encrypted = DB::table('chat_messages')->find($id)->body;
        $this->assertNotSame('Pesan lama', $encrypted);
        $this->assertSame('Pesan lama', Crypt::decryptString($encrypted));
        $this->artisan('itflow:encrypt-chat --batch=1')->assertSuccessful();
        $this->assertSame($encrypted, DB::table('chat_messages')->find($id)->body);
        $this->getJson("/chat/api/rooms/$room/messages")->assertJsonPath('messages.0.body', 'Pesan lama');
    }
}
