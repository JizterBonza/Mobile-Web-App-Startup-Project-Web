<?php

namespace App\Services;

use App\Events\OrdersChanged;
use App\Models\FarmOrder;
use App\Models\Order;
use App\Models\Shop;

class OrderRealtimeService
{
    public function __construct(private readonly SafeBroadcastDispatcher $broadcasts) {}

    public function shopOrder(int $orderId, array $previousRiderIds = [], bool $newlyVisible = false): void
    {
        $order = Order::query()->find($orderId);
        if (! $order) {
            return;
        }

        $legs = $order->orderShops()->get(['shop_id', 'rider_id']);
        $shopIds = $legs->pluck('shop_id')->merge($order->orderItems()->distinct()->pluck('shop_id'))->filter()->unique();
        $agrivetIds = Shop::query()->whereKey($shopIds->all())->whereNotNull('agrivet_id')->distinct()->pluck('agrivet_id');
        $channels = [
            ...$shopIds->map(fn ($id) => 'shop.'.$id),
            ...$agrivetIds->map(fn ($id) => 'agrivet-orders.'.$id),
            ...$this->userChannels([$order->user_id, ...$legs->pluck('rider_id'), ...$previousRiderIds]),
        ];

        if ($agrivetIds->isNotEmpty()) {
            $channels[] = 'logistics-orders';
        }

        $this->publish($channels, $order->getConnectionName(), $newlyVisible && $shopIds->isNotEmpty() ? (int) $order->id : null);
    }

    public function farmOrder(FarmOrder $order): void
    {
        $channels = [
            'farm.'.$order->farm_id,
            ...$this->userChannels([$order->customer_id, $order->shipping_partner_id, $order->getOriginal('shipping_partner_id')]),
        ];

        $wasAvailable = $order->getOriginal('status') === 'prepared'
            && $order->getOriginal('fulfillment_method') === 'delivery'
            && ! $order->getOriginal('shipping_partner_id')
            && $order->getOriginal('deposit_paid_at');
        $isAvailable = $order->status === 'prepared' && $order->fulfillment_method === 'delivery'
            && ! $order->shipping_partner_id && $order->deposit_paid_at;
        if ($wasAvailable || $isAvailable) {
            $channels[] = 'shipping-orders';
        }

        $newlyVisible = $order->deposit_paid_at && ! $order->getOriginal('deposit_paid_at');
        $this->publish($channels, $order->getConnectionName(), $newlyVisible ? (int) $order->order_id : null);
    }

    private function userChannels(array $ids): array
    {
        return collect($ids)->filter()->map(fn ($id) => 'App.Models.User.'.$id)->all();
    }

    private function publish(array $channels, ?string $connection, ?int $newOrderId): void
    {
        // Pusher-compatible transports accept at most 100 channels per publish.
        foreach (array_chunk(array_unique($channels), 100) as $batch) {
            $this->broadcasts->dispatch(new OrdersChanged($batch, $newOrderId), $connection);
        }
    }
}
