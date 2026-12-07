<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use App\Events\ChatMessageSent;
use Tests\TestCase;

class ItFlowChatTest extends TestCase
{
    use DatabaseMigrations;

    private function member(string $nip, string $role): User
    {
        return User::create(['nip' => $nip, 'name' => $nip, 'role' => $role, 'password' => 'password123', 'is_active' => true]);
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
