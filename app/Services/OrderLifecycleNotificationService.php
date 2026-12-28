<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderShop;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class OrderLifecycleNotificationService
{
    /**
     * @param  array<int, int>  $orderShopIds
     */
    public function notifyOrderAccepted(int $orderId, int $riderId, array $orderShopIds): void
    {
        $orderShopIds = collect($orderShopIds)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        if ($orderShopIds === []) {
            return;
        }

        $order = Order::query()->with('orderDetail')->find($orderId);
        if (! $order) {
            return;
        }

        $shopIds = OrderShop::query()
            ->where('order_id', $orderId)
            ->where('rider_id', $riderId)
            ->whereIn('id', $orderShopIds)
            ->orderBy('id')
            ->pluck('shop_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $data = [
            'order_id' => (int) $order->id,
            'order_code' => $this->orderLabel($order),
            'rider_id' => $riderId,
            'order_shop_ids' => $orderShopIds,
            'shop_ids' => $shopIds,
        ];

        DB::transaction(function () use ($order, $riderId, $data) {
            Notification::createForUser(
                $riderId,
                'order_accepted',
                'Order Accepted',
                "You successfully accepted order {$data['order_code']} for delivery.",
                Notification::CATEGORY_ORDER,
                $order,
                $data,
            );

            Notification::createForUser(
                (int) $order->user_id,
                'order_accepted',
                'Rider Assigned',
                "A rider has accepted order {$data['order_code']} for delivery.",
                Notification::CATEGORY_ORDER,
                $order,
                $data,
            );
        });
    }

    public function notifyShopStaff(Order $order, ?OrderShop $changedLeg = null): void
    {
        $legs = $changedLeg ? collect([$changedLeg]) : $order->orderShops;
        $label = $this->orderLabel($order);
        $update = match (true) {
            ! $changedLeg => 'New paid order',
            $changedLeg->wasChanged('order_status') => $changedLeg->status?->stat_description ?? 'Status updated',
            (bool) $changedLeg->rider_id => 'Rider assigned',
            default => 'Rider unassigned',
        };

        $notified = [];
        foreach ($legs as $leg) {
            $shop = $leg->shop;
            if (! $shop?->agrivet_id) {
                continue;
            }

            $owners = User::where('user_type', User::TYPE_OWNER_MANAGER)
                ->where('agrivet_id', $shop->agrivet_id)->get();
            $vendors = $shop->vendors()->where('users.user_type', User::TYPE_VENDOR)
                ->wherePivot('agrivet_id', $shop->agrivet_id)->wherePivot('status', 'active')->get();

            foreach ($owners->concat($vendors) as $staff) {
                if (isset($notified[$staff->id]) || ! $staff->isActive()) {
                    continue;
                }

                $vendor = $staff->user_type === User::TYPE_VENDOR;
                $url = $vendor
                    ? route('dashboard.vendor', ['tab' => 'orders', 'order' => $order->id, 'shop' => $shop->id], false)
                    : route('dashboard.owner-manager.orders', ['order' => $order->id], false);

                Notification::createForUser(
                    $staff->id,
                    $changedLeg ? 'shop_order_updated' : 'shop_order_paid',
                    $update,
                    "Order {$label} at {$shop->shop_name}: {$update}.",
                    Notification::CATEGORY_ORDER,
                    $order,
                    ['order_id' => $order->id, 'shop_id' => $shop->id],
                    $url,
                );
                $notified[$staff->id] = true;
            }
        }
    }

    public function notifyOrderPickedUp(int $orderShopId, int $riderId): void
    {
        $this->notifyRiderForShopLeg(
            $orderShopId,
            $riderId,
            'order_picked_up',
            'Pickup Successful',
            fn (string $orderCode, string $shopName) => "You successfully picked up order {$orderCode} from {$shopName}.",
            'In-Transit',
        );
    }

    public function notifyOrderDelivered(int $orderShopId, int $riderId): void
    {
        $this->notifyRiderForShopLeg(
            $orderShopId,
            $riderId,
            'order_delivered',
            'Delivery Completed',
            fn (string $orderCode, string $shopName) => "You successfully completed delivery for order {$orderCode} from {$shopName}.",
            'Delivered',
        );
    }

    /**
     * @param  callable(string, string): string  $message
     */
    private function notifyRiderForShopLeg(
        int $orderShopId,
        int $riderId,
        string $type,
        string $title,
        callable $message,
        string $status,
    ): void {
        $orderShop = OrderShop::query()
            ->with(['order.orderDetail', 'shop'])
            ->where('rider_id', $riderId)
            ->find($orderShopId);

        if (! $orderShop?->order) {
            return;
        }

        $orderCode = $this->orderLabel($orderShop->order);
        $shopName = trim((string) ($orderShop->shop?->shop_name ?? 'the pickup location'));
        if ($shopName === '') {
            $shopName = 'the pickup location';
        }

        Notification::createForUser(
            $riderId,
            $type,
            $title,
            $message($orderCode, $shopName),
            Notification::CATEGORY_ORDER,
            $orderShop->order,
            [
                'order_id' => (int) $orderShop->order_id,
                'order_code' => $orderCode,
                'rider_id' => $riderId,
                'order_shop_id' => (int) $orderShop->id,
                'shop_id' => (int) $orderShop->shop_id,
                'shop_name' => $shopName,
                'status' => $status,
            ],
        );
    }

    private function orderLabel(Order $order): string
    {
        $code = trim((string) ($order->orderDetail?->order_code ?? ''));

        return $code !== '' ? $code : 'ORD-'.$order->id;
    }
}
