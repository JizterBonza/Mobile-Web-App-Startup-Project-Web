<?php

namespace App\Providers;

use App\Models\FarmOrder;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderItem;
use App\Models\OrderShop;
use App\Services\OrderRealtimeService;
use App\Services\ShopWalletService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        require base_path('routes/channels.php');
        \App\Models\Notification::observe(\App\Observers\NotificationObserver::class);

        FarmOrder::saved(fn (FarmOrder $order) => app(OrderRealtimeService::class)->farmOrder($order));

        OrderShop::updated(function (OrderShop $leg) {
            if ($leg->wasChanged(['order_status', 'rider_id'])) {
                app(OrderRealtimeService::class)->shopOrder((int) $leg->order_id, [$leg->getOriginal('rider_id')]);
            }
        });

        OrderDetail::updated(function (OrderDetail $detail) {
            $orderId = Order::query()->where('order_detail_id', $detail->id)->value('id');
            if ($orderId) {
                app(OrderRealtimeService::class)->shopOrder(
                    (int) $orderId,
                    newlyVisible: $detail->wasChanged('payment_status') && $detail->payment_status === 'paid',
                );
            }
        });

        OrderItem::updated(function (OrderItem $item) {
            if ($item->wasChanged('item_status')) {
                app(ShopWalletService::class)->creditFromOrderItem($item);
                app(OrderRealtimeService::class)->shopOrder((int) $item->order_id);
            }
        });
    }
}
