<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class RiderOrdersChanged implements ShouldBroadcastNow
{
    public const CHANNEL = 'rider-orders';

    public function broadcastOn(): array
    {
        return [new PrivateChannel(self::CHANNEL)];
    }

    public function broadcastAs(): string
    {
        return 'rider.orders.changed';
    }

    public function broadcastWith(): array
    {
        return [];
    }
}
