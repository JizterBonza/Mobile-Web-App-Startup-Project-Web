<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AddressController;
use App\Http\Controllers\Api\SocialAuthController;
use App\Http\Controllers\AppReleaseApiController;
use App\Http\Controllers\BreederPostController;
use App\Http\Controllers\BreederPostCommentController;
use App\Http\Controllers\BreederPostEngagementController;
use App\Http\Controllers\BreederProfileController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerShopMessageController;
use App\Http\Controllers\FarmApiController;
use App\Http\Controllers\FeaturedApiController;
use App\Http\Controllers\FarmCheckoutController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\KlasrumApiController;
use App\Http\Controllers\MobileAuthController;
use App\Http\Controllers\MobileController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentMethodController;
use App\Http\Controllers\PayoutController;
use App\Http\Controllers\PODController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VoucherApiController;
use App\Http\Controllers\BroadcastAuthorizationController;
use Illuminate\Http\Request;

/*
|--------------------------------------------------------------------------
| Public routes
|--------------------------------------------------------------------------
*/

Route::post('register', [MobileAuthController::class, 'register']);
Route::post('login', [MobileAuthController::class, 'login']);
Route::post('refresh', [MobileAuthController::class, 'refresh']);
Route::post('forgot-password', [MobileAuthController::class, 'forgotPassword']);
Route::post('reset-password', [MobileAuthController::class, 'resetPassword']);
Route::post('auth/google/token', [SocialAuthController::class, 'googleToken']);

Route::prefix('auth')->group(function () {
    Route::get('{provider}/redirect', [SocialAuthController::class, 'redirect']);
    Route::get('{provider}/callback', [SocialAuthController::class, 'callback']);
});

// Catalog / search
Route::get('search', [SearchController::class, 'index']);

Route::get('categories', [CategoryController::class, 'index']);
Route::get('categories/{id}', [CategoryController::class, 'show']);

// Mobile app releases (version check + tracked APK download)
Route::get('app-releases/latest', [AppReleaseApiController::class, 'latest'])
    ->middleware('throttle:60,1')
    ->name('api.app-releases.latest');
Route::get('app-releases/{release}/download', [AppReleaseApiController::class, 'download'])
    ->middleware('throttle:20,1')
    ->name('api.app-releases.download');

Route::get('klasrum/categories', [KlasrumApiController::class, 'categories']);
Route::get('klasrum/contents', [KlasrumApiController::class, 'contents']);
Route::get('klasrum', [KlasrumApiController::class, 'index']);
Route::get('klasrum/{id}', [KlasrumApiController::class, 'show']);

Route::get('/items/search', [ItemController::class, 'search']);
Route::get('items', [ItemController::class, 'index']);
Route::get('items/random', [ItemController::class, 'random']);
Route::get('items/on-sale', [ItemController::class, 'onSale']);
Route::get('items/bundled', [ItemController::class, 'bundled']);
Route::get('items/shop/{shopId}/category/{categoryId}', [ItemController::class, 'getByShopAndCategory']);
// Must be registered before items/{id} so "ordered" is not captured as an id
Route::get('items/ordered/user/{userId}', [ItemController::class, 'getOrderedByUser'])
    ->middleware(['auth:sanctum', 'account.active']);
Route::get('items/{id}/reviews', [ItemController::class, 'getItemWithReviews']);
Route::get('items/{id}', [ItemController::class, 'show']);

Route::get('shops/search', [ShopController::class, 'search']);
Route::get('shops/nearby', [ShopController::class, 'nearby']);
Route::get('shops', [ShopController::class, 'index']);
Route::get('shops/agrivet/{agrivetId}', [ShopController::class, 'getByAgrivetId']);
Route::get('shops/{id}/items', [ShopController::class, 'getShopWithItems']);
Route::get('shops/{id}/reviews', [ShopController::class, 'getShopWithReviews']);
Route::get('shops/{id}', [ShopController::class, 'show']);

// Mobile farm discovery and individual / bundle listings
Route::get('farms/search', [FarmApiController::class, 'search']);
Route::get('farms/nearby', [FarmApiController::class, 'nearby']);
Route::get('farms', [FarmApiController::class, 'index']);
Route::get('farms/{id}/bloodlines', [FarmApiController::class, 'bloodlines'])->whereNumber('id');
Route::get('farms/{id}/listings', [FarmApiController::class, 'farmListings'])->whereNumber('id');
Route::get('farms/{id}', [FarmApiController::class, 'show'])->whereNumber('id');

// Mobile Featured Section. Same product and store objects as items/shops, farms as farm discovery.
Route::get('featured', [FeaturedApiController::class, 'index']);
Route::get('featured/products', [FeaturedApiController::class, 'products']);
Route::get('featured/agrivet-stores', [FeaturedApiController::class, 'agrivetStores']);
Route::get('featured/farms', [FeaturedApiController::class, 'farms']);
Route::get('farm-gamefowl-listings', [FarmApiController::class, 'listings']);
Route::get('farm-gamefowl-listings/{id}', [FarmApiController::class, 'listing'])->whereNumber('id');

// Reference data
Route::get('delivery-methods', [MobileController::class, 'getDeliveryMethods']);
Route::get('payment-methods/active', [PaymentMethodController::class, 'getActive']);
Route::get('order-statuses', [MobileController::class, 'getOrderStatuses']);
Route::get('addresses/types', [AddressController::class, 'getAddressTypes']);

// PayMongo callbacks (signature / redirect — not bearer-auth)
Route::get('/payment-success', [PaymentController::class, 'paymentSuccess'])->middleware('throttle:60,1');
Route::get('/payment-cancel', [PaymentController::class, 'paymentCancel'])->middleware('throttle:60,1');
Route::post('/payment/webhook', [PaymentController::class, 'handleWebhook']);

/*
|--------------------------------------------------------------------------
| Authenticated routes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'account.active'])->group(function () {
    Route::get('breeders/{breeder}', [BreederProfileController::class, 'show'])->whereNumber('breeder');
    Route::get('breeders/{breeder}/posts', [BreederPostController::class, 'forBreeder'])->whereNumber('breeder');

    // Breeder mobile feed. Keep /mine before the numeric post routes.
    Route::get('breeder-posts', [BreederPostController::class, 'index']);
    Route::get('breeder-posts/mine', [BreederPostController::class, 'mine']);
    Route::get('breeder-posts/{post}', [BreederPostController::class, 'show'])->whereNumber('post');
    Route::get('breeder-posts/{post}/comments', [BreederPostCommentController::class, 'index'])->whereNumber('post');

    Route::middleware('throttle:60,1')->group(function () {
        Route::post('breeder-posts', [BreederPostController::class, 'store']);
        Route::patch('breeder-posts/{post}', [BreederPostController::class, 'update'])->whereNumber('post');
        Route::delete('breeder-posts/{post}', [BreederPostController::class, 'destroy'])->whereNumber('post');
        Route::put('breeder-posts/{post}/like', [BreederPostEngagementController::class, 'like'])->whereNumber('post');
        Route::delete('breeder-posts/{post}/like', [BreederPostEngagementController::class, 'unlike'])->whereNumber('post');
        Route::post('breeder-posts/{post}/comments', [BreederPostCommentController::class, 'store'])->whereNumber('post');
        Route::patch('breeder-posts/{post}/comments/{comment}', [BreederPostCommentController::class, 'update'])->whereNumber(['post', 'comment']);
        Route::delete('breeder-posts/{post}/comments/{comment}', [BreederPostCommentController::class, 'destroy'])->whereNumber(['post', 'comment']);
        Route::put('breeders/{breeder}/follow', [BreederPostEngagementController::class, 'follow'])->whereNumber('breeder');
        Route::delete('breeders/{breeder}/follow', [BreederPostEngagementController::class, 'unfollow'])->whereNumber('breeder');
    });

    Route::get('farm-cart', [FarmCheckoutController::class, 'cart']);
    Route::post('farm-cart/items', [FarmCheckoutController::class, 'addCart']);
    Route::patch('farm-cart/items/{id}', [FarmCheckoutController::class, 'updateCart'])->whereNumber('id');
    Route::delete('farm-cart/items/{id}', [FarmCheckoutController::class, 'deleteCart'])->whereNumber('id');
    Route::post('farm-checkout/quote', [FarmCheckoutController::class, 'quote'])->middleware('throttle:60,1');
    Route::get('farm-orders', [FarmCheckoutController::class, 'index']);
    Route::post('farm-orders', [FarmCheckoutController::class, 'store'])->middleware('throttle:30,1');
    Route::get('farm-orders/{id}', [FarmCheckoutController::class, 'show'])->whereNumber('id');
    Route::post('farm-orders/{id}/payment-session', [FarmCheckoutController::class, 'paymentSession'])->whereNumber('id')->middleware('throttle:20,1');
    Route::post('farm-orders/{id}/cancel', [FarmCheckoutController::class, 'cancel'])->whereNumber('id');
    Route::post('farm-orders/{id}/confirm', [FarmCheckoutController::class, 'confirm'])->whereNumber('id');
    Route::put('admin/farm-orders/{id}/shipping-partner', [FarmCheckoutController::class, 'assignPartner'])->whereNumber('id');
    Route::put('admin/farm-orders/{id}/resolve-hold', [FarmCheckoutController::class, 'resolveHold'])->whereNumber('id');
    Route::get('shipping-partner/farm-orders', [FarmCheckoutController::class, 'partnerIndex']);
    Route::put('farm-orders/{id}/shipping-confirmation', [FarmCheckoutController::class, 'shippingConfirmation'])->whereNumber('id');
    Route::put('farm-orders/{id}/pickup-schedule', [FarmCheckoutController::class, 'pickupSchedule'])->whereNumber('id');

    // Private channel auth for mobile (Sanctum Bearer token)
    Route::post('broadcasting/auth', BroadcastAuthorizationController::class)
        ->middleware('throttle:120,1');

    // Session / profile
    Route::post('logout', [MobileAuthController::class, 'logout']);
    Route::get('profile', function (Request $request) {
        return response()->json($request->user());
    });
    Route::get('badges', [MobileController::class, 'badges']);
    Route::match(['put', 'post'], 'profile/update', [UserController::class, 'updateMobile']);
    Route::put('profile/change-password', [UserController::class, 'updatePasswordMobile']);

    // Vouchers / checkout
    Route::post('vouchers/validate', [VoucherApiController::class, 'validateCode']);
    Route::post('orders/calculate-fee', [OrderController::class, 'calculateFee']);
    Route::post('orders/create', [OrderController::class, 'store']);

    // Orders
    Route::get('orders', [OrderController::class, 'index']);
    Route::get('orders/ready-for-delivery', [OrderController::class, 'getReadyForDelivery']);
    Route::get('rider/active-deliveries', [OrderController::class, 'getActiveDeliveries']);
    Route::get('rider/active-deliveries/{order_id}', [OrderController::class, 'getActiveDelivery'])
        ->whereNumber('order_id');
    Route::get('rider/deliveries', [OrderController::class, 'getRiderDeliveryHistory']);
    Route::get('rider/deliveries/{orderId}', [OrderController::class, 'getRiderDelivery'])
        ->whereNumber('orderId');
    Route::post('orders/{id}/accept', [OrderController::class, 'accept']);
    Route::get('orders/user/{userId}', [OrderController::class, 'getByUser']);
    Route::get('orders/rider/{riderId}', [OrderController::class, 'getByRider']);
    Route::get('orders/details/user/{userId}', [OrderController::class, 'getOrderDetailsByUser']);
    Route::get('orders/{id}/history', [OrderController::class, 'history']);
    Route::get('orders/{id}', [OrderController::class, 'show']);
    Route::put('orders/{id}', [OrderController::class, 'update']);
    Route::put('orders/{id}/status', [OrderController::class, 'updateStatus']);
    Route::delete('orders/{id}', [OrderController::class, 'destroy']);

    // Item CRUD (vendor/admin — auth required; role checks can be added later)
    Route::post('items', [ItemController::class, 'store']);
    Route::put('items/{id}', [ItemController::class, 'update']);
    Route::delete('items/{id}', [ItemController::class, 'destroy']);

    // Shop reviews + shop CRUD
    Route::post('shops/{id}/reviews', [ShopController::class, 'storeReview']);
    Route::post('shops/check-zone-coverage', [ShopController::class, 'checkZoneCoverage']);
    Route::post('shops', [ShopController::class, 'store']);
    Route::put('shops/{id}', [ShopController::class, 'update']);
    Route::delete('shops/{id}', [ShopController::class, 'destroy']);

    // Proof of Delivery
    Route::post('pod/upload', [PODController::class, 'store']);
    Route::get('pod/order/{orderId}', [PODController::class, 'getByOrder']);
    Route::get('pod/rider/{riderId}', [PODController::class, 'getByRider']);
    Route::get('pod/show/{id}', [PODController::class, 'show']);
    Route::put('pod/update/{id}', [PODController::class, 'update']);
    Route::delete('pod/delete/{id}', [PODController::class, 'destroy']);

    // Cart
    Route::get('carts', [CartController::class, 'index']);
    Route::get('carts/user/{userId}', [CartController::class, 'getByUser']);
    Route::get('carts/user/{userId}/count', [CartController::class, 'countByUser']);
    Route::get('carts/{id}', [CartController::class, 'show']);
    Route::post('carts/add', [CartController::class, 'store']);
    Route::put('carts/{id}', [CartController::class, 'update']);
    Route::delete('carts/delete/{id}', [CartController::class, 'destroy']);
    Route::post('carts/clear', [CartController::class, 'clear']);

    // Favorites
    Route::get('favorites', [FavoriteController::class, 'index']);
    Route::get('favorites/user/{userId}', [FavoriteController::class, 'getByUser']);
    Route::get('favorites/{id}', [FavoriteController::class, 'show']);
    Route::post('favorites/add', [FavoriteController::class, 'store']);
    Route::delete('favorites/delete/{id}', [FavoriteController::class, 'destroy']);
    Route::post('favorites/remove', [FavoriteController::class, 'removeByUserAndItem']);
    Route::post('favorites/toggle', [FavoriteController::class, 'toggle']);
    Route::post('favorites/check', [FavoriteController::class, 'check']);

    // Addresses
    Route::get('addresses', [AddressController::class, 'index']);
    Route::get('addresses/user/{userId}', [AddressController::class, 'getByUser']);
    Route::get('addresses/user/{userId}/default', [AddressController::class, 'getDefault']);
    Route::get('addresses/{id}', [AddressController::class, 'show']);
    Route::post('addresses', [AddressController::class, 'store']);
    Route::put('addresses/{id}', [AddressController::class, 'update']);
    Route::put('addresses/{id}/set-default', [AddressController::class, 'setDefault']);
    Route::delete('addresses/{id}', [AddressController::class, 'destroy']);
    Route::post('addresses/{id}/restore', [AddressController::class, 'restore']);

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/by-category', [NotificationController::class, 'byCategory']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::get('/notifications/user/{userId}/unread-count', [NotificationController::class, 'unreadCountByUser']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);
    Route::delete('/notifications/{id}', [NotificationController::class, 'destroy'])->whereNumber('id');
    Route::delete('/notifications/clear-read', [NotificationController::class, 'clearRead']);

    // Customer ↔ shop messaging
    Route::get('messages', [CustomerShopMessageController::class, 'index']);
    Route::get('messages/unread-count', [CustomerShopMessageController::class, 'unreadCount']);
    Route::get('shops/{shopId}/messages/products', [CustomerShopMessageController::class, 'products']);
    Route::post('shops/{shopId}/messages', [CustomerShopMessageController::class, 'start']);
    Route::get('farms/{farmId}/messages/products', [CustomerShopMessageController::class, 'farmProducts']);
    Route::post('farms/{farmId}/messages', [CustomerShopMessageController::class, 'startFarm']);
    Route::get('messages/{conversationId}', [CustomerShopMessageController::class, 'show']);
    Route::post('messages/{conversationId}', [CustomerShopMessageController::class, 'send']);
    Route::post('messages/{conversationId}/read', [CustomerShopMessageController::class, 'markRead'])
        ->whereNumber('conversationId');

    // Activity logs (admin audit trail)
    Route::get('activity-logs', [ActivityLogController::class, 'index']);
    Route::get('activity-logs/{id}', [ActivityLogController::class, 'show']);

    // Payments (order-scoped / intent creation)
    Route::post('/payment/intent', [PaymentController::class, 'createIntent'])->middleware('throttle:20,1');
    Route::post('/payment/attach', [PaymentController::class, 'attachPayment'])->middleware('throttle:20,1');
    Route::post('/payment/checkout', [PaymentController::class, 'checkout'])->middleware('throttle:20,1');
    Route::get('/payment/checkout-url/{orderId}', [PaymentController::class, 'getCheckoutUrlByOrderId'])->middleware('throttle:20,1');
    Route::post('/orders/{orderId}/payment-session', [PaymentController::class, 'getCheckoutUrlByOrderId'])->whereNumber('orderId')->middleware('throttle:20,1');
    Route::get('/payment/status/{orderId}', [PaymentController::class, 'getPaymentStatusByOrderId'])->middleware('throttle:60,1');
});
/*
|--------------------------------------------------------------------------
| Payout automation (API key or Sanctum)
|--------------------------------------------------------------------------
*/

Route::middleware('payout.automation')->group(function () {
    Route::get('payouts', [PayoutController::class, 'index']);
    Route::post('payouts/status', [PayoutController::class, 'updateStatus']);
});
