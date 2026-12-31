<?php

namespace App\Events;

use App\Services\SafeBroadcastDispatcher;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class ShopListingsChanged implements ShouldBroadcastNow
{
    public function __construct(private array $shopIds) {}

    public static function forShops(array $shopIds): void
    {
        foreach (array_chunk(array_unique($shopIds), 100) as $batch) {
            app(SafeBroadcastDispatcher::class)->dispatch(new self($batch));
        }
    }

    public function broadcastOn(): array
    {
        return array_map(fn ($id) => new PrivateChannel('shop.'.$id), $this->shopIds);
    }

    public function broadcastAs(): string
    {
        return 'listings.changed';
    }

    public function broadcastWith(): array
    {
        return [];
    }
}
