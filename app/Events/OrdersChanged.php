<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class OrdersChanged implements ShouldBroadcastNow
{
    public function __construct(private array $channels, private ?int $newOrderId = null) {}

    public function broadcastOn(): array
    {
        return array_map(fn (string $channel) => new PrivateChannel($channel), $this->channels);
    }

    public function broadcastAs(): string
    {
        return 'orders.changed';
    }

    public function broadcastWith(): array
    {
        return $this->newOrderId === null ? [] : ['new_order_id' => $this->newOrderId];
    }
}
