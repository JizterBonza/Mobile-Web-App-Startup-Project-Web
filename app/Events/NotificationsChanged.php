<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class NotificationsChanged implements ShouldBroadcastNow
{
    public function __construct(
        public int $userId,
        public string $change,
        public ?int $notificationId = null,
        public ?string $occurredAt = null,
    ) {
        $this->occurredAt ??= now()->toIso8601String();
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('App.Models.User.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'notifications.changed';
    }

    public function broadcastWith(): array
    {
        return [
            'user_id' => $this->userId,
            'notification_id' => $this->notificationId,
            'change' => $this->change,
            'occurred_at' => $this->occurredAt,
        ];
    }
}
