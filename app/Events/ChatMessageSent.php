<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class ChatMessageSent implements ShouldBroadcastNow
{
    use InteractsWithSockets;

    public function __construct(public int $messageId, public int $roomId, public int $senderId, public array $participants, public bool $general, public string $workspace = 'it') {}

    public function broadcastOn(): array
    {
        $prefix = $this->workspace === 'it' ? 'itflow.chat' : 'itflow.chat.'.$this->workspace;

        return $this->general
            ? [new PrivateChannel($prefix.'.general')]
            : array_map(fn ($id) => new PrivateChannel($prefix.'.user.'.$id), $this->participants);
    }

    public function broadcastAs(): string
    {
        return 'chat.message';
    }

    public function broadcastWith(): array
    {
        return ['id' => $this->messageId, 'room_id' => $this->roomId, 'user_id' => $this->senderId];
    }
}
