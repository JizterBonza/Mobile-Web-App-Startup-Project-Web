<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\AgrivetController;
use App\Http\Controllers\AppReleaseController;
use App\Http\Controllers\MobileMaintenanceController;
use App\Http\Controllers\BreederController;
use App\Http\Controllers\FarmController;
use App\Http\Controllers\FeaturedSectionController;
use App\Http\Controllers\LogisticsCoordinationController;
use App\Http\Controllers\GamefowlCatalogController;
use App\Http\Controllers\GamefowlLookupController;
use App\Http\Controllers\VendorController;
use App\Http\Controllers\ProductImageController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\SubCategoryController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\PaymentMethodController;
use App\Http\Controllers\ContactMessageController;
use App\Http\Controllers\DeliveryMethodController;
use App\Http\Controllers\DeliveryRevenueSettingController;
use App\Http\Controllers\DistrictController;
use App\Http\Controllers\ZoneController;
use App\Http\Controllers\SuperAdminProductController;
use App\Http\Controllers\ProductCatalogRequestController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ShippingPartnerController;
use App\Http\Controllers\ShippingPartnerDashboardController;
use App\Http\Controllers\ShopMessageController;
use App\Http\Controllers\SupportTicketController;
use App\Http\Controllers\VoucherController;
use App\Http\Controllers\PayoutRecordController;
use App\Http\Controllers\RefundController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\KlasrumCategoryController;
use App\Http\Controllers\KlasrumContentController;
use App\Http\Controllers\KlasrumPostEngagementController;
use App\Http\Controllers\PublicStorageController;
use App\Http\Controllers\PublicAppDownloadController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::post('/broadcasting/auth', \App\Http\Controllers\BroadcastAuthorizationController::class)
    ->middleware(['auth:web', 'session.valid', 'throttle:120,1'])
    ->name('broadcasting.auth');

Route::post('/dashboard/notifications/{id}/open', [NotificationController::class, 'open'])
    ->middleware(['auth', 'session.valid'])
    ->name('dashboard.notifications.open');

Route::get('/', function () {
    $dashboard = auth()->user()?->getWebDashboardUrl();

    if ($dashboard) {
        return redirect($dashboard);
    }

    return Inertia::render('Welcome');
});

Route::get('/download/android', [PublicAppDownloadController::class, 'android'])
    ->middleware('throttle:20,1')
    ->name('download.android');

Route::post('/contact', [ContactMessageController::class, 'publicStore'])
    ->middleware('throttle:5,1')
    ->name('contact.store');

Route::get('/privacy-policy', function () {
    return Inertia::render('Legal/PrivacyPolicy');
})->name('privacy-policy');

Route::get('/terms-and-conditions', function () {
    return Inertia::render('Legal/TermsAndConditions');
})->name('terms-and-conditions');

Route::get('/cookie-policy', function () {
    return Inertia::render('Legal/CookiePolicy');
})->name('cookie-policy');

Route::get('/refund-policy', function () {
    return Inertia::render('Legal/RefundAndCancellationPolicy');
})->name('refund-policy');

Route::get('/storage/{path}', [PublicStorageController::class, 'show'])
    ->where('path', '.*')
    ->name('storage.public');

Route::middleware(['auth', 'session.valid', 'user.type:super_admin|admin|owner_manager'])->prefix('klasrum')->name('klasrum.')->group(function () {
    Route::get('/', [KlasrumContentController::class, 'index'])->name('index');
    Route::post('/media', [KlasrumContentController::class, 'uploadMedia'])->name('media.upload');
    Route::get('/articles/{content}', [KlasrumContentController::class, 'showArticle'])->whereNumber('content')->name('articles.show');
    Route::get('/posts/{post}', [KlasrumContentController::class, 'showPost'])->whereNumber('post')->name('posts.show');
    Route::post('/users/{user}/follow', [KlasrumPostEngagementController::class, 'toggleFollow'])->whereNumber('user')->name('users.follow');
    Route::post('/posts/{post}/reactions', [KlasrumPostEngagementController::class, 'toggleReaction'])->whereNumber('post')->name('posts.react');
    Route::post('/posts/{post}/comments', [KlasrumPostEngagementController::class, 'storeComment'])->whereNumber('post')->name('posts.comments.store');
    Route::delete('/posts/{post}/comments/{comment}', [KlasrumPostEngagementController::class, 'destroyComment'])->whereNumber('post')->whereNumber('comment')->name('posts.comments.destroy');
});

Route::middleware(['auth', 'session.valid', 'user.type:super_admin|admin'])->prefix('klasrum')->name('klasrum.')->group(function () {
    Route::get('/posts/new', [KlasrumContentController::class, 'createPost'])->name('posts.create');
    Route::post('/posts', [KlasrumContentController::class, 'storePost'])->name('posts.store');
    Route::get('/new', [KlasrumContentController::class, 'create'])->name('create');
    Route::get('/posts/{post}/edit', [KlasrumContentController::class, 'editPost'])->whereNumber('post')->name('posts.edit');
    Route::post('/posts/{post}', [KlasrumContentController::class, 'updatePost'])->whereNumber('post')->name('posts.update');
    Route::post('/', [KlasrumContentController::class, 'store'])->name('store');
    Route::post('/categories', [KlasrumCategoryController::class, 'store'])->name('categories.store');
    Route::put('/categories/{category}', [KlasrumCategoryController::class, 'update'])->whereNumber('category')->name('categories.update');
    Route::delete('/categories/{category}', [KlasrumCategoryController::class, 'destroy'])->name('categories.destroy')->whereNumber('category');
    Route::get('/{content}/edit', [KlasrumContentController::class, 'edit'])->name('edit')->whereNumber('content');
    Route::post('/{content}', [KlasrumContentController::class, 'update'])->name('update')->whereNumber('content');
    Route::delete('/{content}', [KlasrumContentController::class, 'destroy'])->name('destroy')->whereNumber('content');
    Route::post('/{content}/toggle-publish', [KlasrumContentController::class, 'togglePublish'])->name('toggle-publish')->whereNumber('content');
});

Route::get('/admin', function () {
    $dashboard = auth()->user()?->getWebDashboardUrl();

    return redirect($dashboard ?? '/login');
});
Route::redirect('/register', '/login');
Route::redirect('/register-store', '/login');

// Authentication Routes
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('auth.google');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');
Route::post('/auth/google/token', [GoogleAuthController::class, 'token'])->name('auth.google.token');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::get('/session/check', [AuthController::class, 'checkSession'])->middleware('auth');

// Profile and Settings Routes (available to all authenticated users)
Route::middleware(['auth', 'session.valid'])->group(function () {
    Route::get('/profile', [UserController::class, 'showProfile'])->name('profile.show');
    Route::put('/profile', [UserController::class, 'updateProfile'])->name('profile.update');
    Route::get('/settings', [UserController::class, 'showSettings'])->name('settings.show');
    Route::put('/settings/password', [UserController::class, 'updatePassword'])->name('settings.password');
});

// Protected Routes - User Type Specific Dashboards
Route::get('/dashboard/super-admin', [DashboardController::class, 'superAdmin'])
    ->middleware(['auth', 'session.valid', 'user.type:super_admin'])->name('dashboard.super-admin');

Route::middleware(['auth', 'session.valid', 'user.type:super_admin'])
    ->prefix('dashboard/super-admin/selling-options')
    ->controller(\App\Http\Controllers\SellingOptionController::class)
    ->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::put('/{sellingOption}', 'update');
        Route::delete('/{sellingOption}', 'destroy');
    });

Route::get('/dashboard/super-admin/products/create', [SuperAdminProductController::class, 'create'])
    ->middleware(['auth', 'session.valid', 'user.type:super_admin'])
    ->name('dashboard.super-admin.products.create');

Route::post('/dashboard/super-admin/products', [SuperAdminProductController::class, 'store'])
    ->middleware(['auth', 'session.valid', 'user.type:super_admin'])
    ->name('dashboard.super-admin.products.store');

Route::get('/dashboard/super-admin/products', [SuperAdminProductController::class, 'index'])
    ->middleware(['auth', 'session.valid', 'user.type:super_admin'])
    ->name('dashboard.super-admin.products');

Route::get('/dashboard/super-admin/products/inactive', [SuperAdminProductController::class, 'inactive'])
    ->middleware(['auth', 'session.valid', 'user.type:super_admin'])
    ->name('dashboard.super-admin.products.inactive');

foreach (['super_admin' => 'super-admin', 'admin' => 'admin'] as $gamefowlRole => $gamefowlSegment) {
    Route::middleware(['auth', 'session.valid', "user.type:{$gamefowlRole}"])
        ->prefix("dashboard/{$gamefowlSegment}")
        ->name("dashboard.{$gamefowlSegment}.")
        ->group(function () {
            Route::get('gamefowls', [GamefowlCatalogController::class, 'index'])->name('gamefowls');
            Route::get('gamefowls/inactive', [GamefowlCatalogController::class, 'inactive'])->name('gamefowls.inactive');
            Route::get('gamefowls/requests', [GamefowlCatalogController::class, 'requests'])->name('gamefowls.requests');
            Route::post('gamefowls/requests/{id}/approve', [GamefowlCatalogController::class, 'approve'])->name('gamefowls.requests.approve');
            Route::post('gamefowls/requests/{id}/reject', [GamefowlCatalogController::class, 'reject'])->name('gamefowls.requests.reject');

            Route::get('gamefowls/bloodlines', [GamefowlLookupController::class, 'bloodlines'])->name('gamefowls.bloodlines');
            Route::post('gamefowls/bloodlines', [GamefowlLookupController::class, 'storeBloodline'])->name('gamefowls.bloodlines.store');
            Route::get('gamefowls/bloodlines/{id}/rate-history', [GamefowlLookupController::class, 'bloodlineRateHistory'])->name('gamefowls.bloodlines.rate-history');
            Route::put('gamefowls/bloodlines/{id}', [GamefowlLookupController::class, 'updateBloodline'])->name('gamefowls.bloodlines.update');
            Route::delete('gamefowls/bloodlines/{id}', [GamefowlLookupController::class, 'destroyBloodline'])->name('gamefowls.bloodlines.destroy');

            Route::get('gamefowls/age-types', [GamefowlLookupController::class, 'ageTypes'])->name('gamefowls.age-types');
            Route::post('gamefowls/age-types', [GamefowlLookupController::class, 'storeAgeType'])->name('gamefowls.age-types.store');
            Route::put('gamefowls/age-types/{id}', [GamefowlLookupController::class, 'updateAgeType'])->name('gamefowls.age-types.update');
            Route::delete('gamefowls/age-types/{id}', [GamefowlLookupController::class, 'destroyAgeType'])->name('gamefowls.age-types.destroy');

            Route::get('gamefowls/classes', [GamefowlLookupController::class, 'classes'])->name('gamefowls.classes');
            Route::post('gamefowls/classes', [GamefowlLookupController::class, 'storeClass'])->name('gamefowls.classes.store');
            Route::put('gamefowls/classes/{id}', [GamefowlLookupController::class, 'updateClass'])->name('gamefowls.classes.update');
            Route::delete('gamefowls/classes/{id}', [GamefowlLookupController::class, 'destroyClass'])->name('gamefowls.classes.destroy');

            Route::get('gamefowls/{id}/edit', [GamefowlCatalogController::class, 'edit'])->name('gamefowls.edit');
            Route::put('gamefowls/{id}', [GamefowlCatalogController::class, 'update'])->name('gamefowls.update');
            Route::patch('gamefowls/{id}/status', [GamefowlCatalogController::class, 'updateStatus'])->name('gamefowls.status');
            Route::delete('gamefowls/{id}', [GamefowlCatalogController::class, 'destroy'])->name('gamefowls.destroy');
            Route::get('gamefowls/{id}', [GamefowlCatalogController::class, 'show'])->name('gamefowls.show');
        });
}

Route::get('/dashboard/super-admin/products/{id}/edit', [SuperAdminProductController::class, 'edit'])
    ->middleware(['auth', 'session.valid', 'user.type:super_admin'])
    ->name('dashboard.super-admin.products.edit');

Route::put('/dashboard/super-admin/products/{id}', [SuperAdminProductController::class, 'update'])
    ->middleware(['auth', 'session.valid', 'user.type:super_admin'])
    ->name('dashboard.super-admin.products.update');

Route::patch('/dashboard/super-admin/products/{id}/status', [SuperAdminProductController::class, 'updateStatus'])
    ->middleware(['auth', 'session.valid', 'user.type:super_admin'])
    ->name('dashboard.super-admin.products.status');

Route::delete('/dashboard/super-admin/products/{id}', [SuperAdminProductController::class, 'destroy'])
    ->middleware(['auth', 'session.valid', 'user.type:super_admin'])
    ->name('dashboard.super-admin.products.destroy');

Route::get('/dashboard/super-admin/products/{id}', [SuperAdminProductController::class, 'show'])
    ->middleware(['auth', 'session.valid', 'user.type:super_admin'])
    ->name('dashboard.super-admin.products.show');

Route::get('/dashboard/super-admin/product-requests', [ProductCatalogRequestController::class, 'index'])
    ->middleware(['auth', 'session.valid', 'user.type:super_admin'])
    ->name('dashboard.super-admin.product-requests');

Route::post('/dashboard/super-admin/product-requests/{id}/approve', [ProductCatalogRequestController::class, 'approve'])
    ->middleware(['auth', 'session.valid', 'user.type:super_admin'])
    ->name('dashboard.super-admin.product-requests.approve');

Route::post('/dashboard/super-admin/product-requests/{id}/reject', [ProductCatalogRequestController::class, 'reject'])
    ->middleware(['auth', 'session.valid', 'user.type:super_admin'])
    ->name('dashboard.super-admin.product-requests.reject');

// User Management Routes
Route::middleware(['auth', 'session.valid', 'user.type:super_admin'])->prefix('dashboard/super-admin/users')->name('dashboard.super-admin.users.')->group(function () {
    Route::get('/', [UserController::class, 'index'])->name('index');
    Route::post('/check-email', [UserController::class, 'checkEmail'])->name('check-email');
    Route::get('/add-admin', [UserController::class, 'createAdmin'])->name('add-admin');
    Route::get('/add-super-admin', [UserController::class, 'createSuperAdmin'])->name('add-super-admin');
    Route::get('/vendor-registration', [UserController::class, 'vendorRegistration'])->name('vendor-registration');
    Route::get('/veterinarian-registration', [UserController::class, 'veterinarianRegistration'])->name('veterinarian-registration');
    Route::get('/rider-registration', [UserController::class, 'riderRegistration'])->name('rider-registration');
    Route::get('/shipping-partner-registration', [UserController::class, 'shippingPartnerRegistration'])->name('shipping-partner-registration');
    Route::get('/breeder-registration', [BreederController::class, 'create'])->name('breeder-registration');
    Route::post('/breeder-registration', [BreederController::class, 'store'])->name('breeder-registration.store');
    Route::post('/clear-all-data', [UserController::class, 'clearAllPlatformData'])->name('clear-all-data');
    Route::post('/', [UserController::class, 'store'])->name('store');
    Route::put('/{id}', [UserController::class, 'update'])->name('update');
    Route::delete('/{id}', [UserController::class, 'deactivate'])->name('deactivate');
});

// Agrivet Management Routes
Route::middleware(['auth', 'session.valid', 'user.type:super_admin'])->prefix('dashboard/super-admin/agrivets')->name('dashboard.super-admin.agrivets.')->group(function () {
    Route::get('/', [AgrivetController::class, 'index'])->name('index');
    Route::get('/create', [AgrivetController::class, 'create'])->name('create');
    Route::post('/setup-wizard', [AgrivetController::class, 'storeSetupWizard'])->name('setup-wizard.store');
    Route::post('/', [AgrivetController::class, 'store'])->name('store');
    
    // Shop Routes (must come before /{id} routes)
    Route::get('/{id}/shops', [AgrivetController::class, 'showShops'])->name('shops.index');
    Route::post('/{id}/shops', [AgrivetController::class, 'storeShop'])->name('shops.store');
    Route::put('/{id}/shops/{shopId}', [AgrivetController::class, 'updateShop'])->name('shops.update');
    Route::delete('/{id}/shops/{shopId}', [AgrivetController::class, 'removeShop'])->name('shops.remove');
    Route::post('/{id}/shops/{shopId}/reactivate', [AgrivetController::class, 'reactivateShop'])->name('shops.reactivate');
    Route::get('/{id}/shops/{shopId}/store-information', [AgrivetController::class, 'showStoreInformation'])->name('shops.store-information');
    Route::post('/{id}/shops/{shopId}/cover-photo', [AgrivetController::class, 'updateShopCoverPhoto'])->name('shops.cover-photo');

    // Shop Vendors Routes
    Route::get('/{id}/shops/{shopId}/vendors', [AgrivetController::class, 'showVendors'])->name('shops.vendors.index');
    Route::post('/{id}/shops/{shopId}/vendors', [AgrivetController::class, 'storeVendor'])->name('shops.vendors.store');
    Route::put('/{id}/shops/{shopId}/vendors/{vendorId}', [AgrivetController::class, 'updateVendor'])->name('shops.vendors.update');
    Route::delete('/{id}/shops/{shopId}/vendors/{vendorId}', [AgrivetController::class, 'removeVendor'])->name('shops.vendors.remove');
    Route::post('/{id}/shops/{shopId}/vendors/add-existing', [AgrivetController::class, 'addExistingVendor'])->name('shops.vendors.add-existing');
    Route::post('/{id}/shops/{shopId}/vendors/{vendorId}/reassign', [AgrivetController::class, 'reassignVendor'])->name('shops.vendors.reassign');
    Route::patch('/{id}/shops/{shopId}/vendors/{vendorId}/status', [AgrivetController::class, 'updateVendorStatus'])->name('shops.vendors.status');

    Route::get('/{id}', [AgrivetController::class, 'show'])->whereNumber('id')->name('show');
    Route::put('/{id}', [AgrivetController::class, 'update'])->name('update');
    Route::delete('/{id}', [AgrivetController::class, 'destroy'])->name('destroy');
});

// Farm Management Routes
Route::middleware(['auth', 'session.valid', 'user.type:super_admin'])->prefix('dashboard/super-admin/shipping-partners')->name('dashboard.super-admin.shipping-partners.')->group(function () {
    Route::get('/', [ShippingPartnerController::class, 'index'])->name('index');
    Route::post('/{id}/users', [ShippingPartnerController::class, 'storeUser'])->name('users.store');
    Route::post('/{id}/users/add-existing', [ShippingPartnerController::class, 'addExistingUser'])->name('users.add-existing');
    Route::put('/{id}', [ShippingPartnerController::class, 'update'])->name('update');
    Route::delete('/{id}', [ShippingPartnerController::class, 'destroy'])->name('destroy');
    Route::get('/{id}', [ShippingPartnerController::class, 'show'])->name('show');
});

Route::middleware(['auth', 'session.valid', 'user.type:super_admin'])->prefix('dashboard/super-admin/farms')->name('dashboard.super-admin.farms.')->group(function () {
    Route::get('/', [FarmController::class, 'index'])->name('index');
    Route::get('/create', [FarmController::class, 'create'])->name('create');
    Route::post('/setup-wizard', [FarmController::class, 'storeSetupWizard'])->name('setup-wizard.store');
    Route::get('/{id}', [FarmController::class, 'show'])->whereNumber('id')->name('show');
    Route::put('/{id}', [FarmController::class, 'update'])->name('update');
    Route::delete('/{id}', [FarmController::class, 'destroy'])->name('destroy');
});

// Super Admin Category Management Routes
Route::middleware(['auth', 'session.valid', 'user.type:super_admin'])->prefix('dashboard/super-admin/categories')->name('dashboard.super-admin.categories.')->group(function () {
    Route::get('/', [CategoryController::class, 'dashboardIndex'])->name('index');
    Route::post('/', [CategoryController::class, 'store'])->name('store');
    Route::get('/{id}/rate-history', [CategoryController::class, 'rateHistory'])->name('rate-history');
    Route::put('/{id}', [CategoryController::class, 'update'])->name('update');
    Route::delete('/{id}', [CategoryController::class, 'destroy'])->name('destroy');
});

// Super Admin Sub-Category Management Routes
Route::middleware(['auth', 'session.valid', 'user.type:super_admin'])->prefix('dashboard/super-admin/sub-categories')->name('dashboard.super-admin.sub-categories.')->group(function () {
    Route::get('/', [SubCategoryController::class, 'dashboardIndex'])->name('index');
    Route::post('/', [SubCategoryController::class, 'store'])->name('store');
    Route::put('/{id}', [SubCategoryController::class, 'update'])->name('update');
    Route::delete('/{id}', [SubCategoryController::class, 'destroy'])->name('destroy');
});

// Super Admin Activity Logs (audit trail)
Route::middleware(['auth', 'session.valid', 'user.type:super_admin'])->prefix('dashboard/super-admin/activity-logs')->name('dashboard.super-admin.activity-logs.')->group(function () {
    Route::get('/', [ActivityLogController::class, 'index'])->name('index');
    Route::get('/{id}', [ActivityLogController::class, 'show'])->name('show');
});

Route::get('/dashboard/super-admin/refunds', [RefundController::class, 'index'])
    ->middleware(['auth', 'session.valid', 'user.type:super_admin'])
    ->name('dashboard.super-admin.refunds');
Route::post('/dashboard/super-admin/refunds/{refund}/refunded', [RefundController::class, 'markRefunded'])
    ->middleware(['auth', 'session.valid', 'user.type:super_admin'])
    ->name('dashboard.super-admin.refunds.refunded');

Route::get('/dashboard/super-admin/payout-records', [PayoutRecordController::class, 'index'])
    ->middleware(['auth', 'session.valid', 'user.type:super_admin'])
    ->name('dashboard.super-admin.payout-records');
Route::post('/dashboard/super-admin/payout-records/run', [PayoutRecordController::class, 'run'])
    ->middleware(['auth', 'session.valid', 'user.type:super_admin'])
    ->name('dashboard.super-admin.payout-records.run');
Route::post('/dashboard/super-admin/payout-records/done', [PayoutRecordController::class, 'markDone'])
    ->middleware(['auth', 'session.valid', 'user.type:super_admin'])
    ->name('dashboard.super-admin.payout-records.done');

// Super Admin Payment Methods
Route::middleware(['auth', 'session.valid', 'user.type:super_admin'])->prefix('dashboard/super-admin/payment-methods')->name('dashboard.super-admin.payment-methods.')->group(function () {
    Route::get('/', [PaymentMethodController::class, 'index'])->name('index');
    Route::post('/', [PaymentMethodController::class, 'store'])->name('store');
    Route::put('/{id}', [PaymentMethodController::class, 'update'])->name('update');
    Route::delete('/{id}', [PaymentMethodController::class, 'destroy'])->name('destroy');
});

// Super Admin Contact Messages
Route::middleware(['auth', 'session.valid', 'user.type:super_admin'])->prefix('dashboard/super-admin/contact-messages')->name('dashboard.super-admin.contact-messages.')->group(function () {
    Route::get('/', [ContactMessageController::class, 'index'])->name('index');
    Route::post('/', [ContactMessageController::class, 'store'])->name('store');
    Route::put('/{id}/read', [ContactMessageController::class, 'markAsRead'])->name('mark-as-read');
    Route::put('/{id}', [ContactMessageController::class, 'update'])->name('update');
    Route::delete('/{id}', [ContactMessageController::class, 'destroy'])->name('destroy');
});

// Super Admin Delivery Methods
Route::middleware(['auth', 'session.valid', 'user.type:super_admin'])->prefix('dashboard/super-admin/delivery-methods')->name('dashboard.super-admin.delivery-methods.')->group(function () {
    Route::get('/', [DeliveryMethodController::class, 'index'])->name('index');
    Route::post('/', [DeliveryMethodController::class, 'store'])->name('store');
    Route::put('/{id}', [DeliveryMethodController::class, 'update'])->name('update');
    Route::delete('/{id}', [DeliveryMethodController::class, 'destroy'])->name('destroy');
});

// Super Admin Delivery Revenue Settings
Route::middleware(['auth', 'session.valid', 'user.type:super_admin'])->prefix('dashboard/super-admin/delivery-revenue-settings')->name('dashboard.super-admin.delivery-revenue-settings.')->group(function () {
    Route::get('/', [DeliveryRevenueSettingController::class, 'index'])->name('index');
    Route::post('/', [DeliveryRevenueSettingController::class, 'store'])->name('store');
    Route::put('/{id}', [DeliveryRevenueSettingController::class, 'update'])->name('update');
    Route::post('/{id}/activate', [DeliveryRevenueSettingController::class, 'activate'])->name('activate');
    Route::delete('/{id}', [DeliveryRevenueSettingController::class, 'destroy'])->name('destroy');
});

// Super Admin Districts
Route::middleware(['auth', 'session.valid', 'user.type:super_admin'])->prefix('dashboard/super-admin/districts')->name('dashboard.super-admin.districts.')->group(function () {
    Route::get('/', [DistrictController::class, 'index'])->name('index');
    Route::post('/', [DistrictController::class, 'store'])->name('store');
    Route::put('/{id}', [DistrictController::class, 'update'])->name('update');
    Route::delete('/{id}', [DistrictController::class, 'destroy'])->name('destroy');
});

// Super Admin Zones
Route::middleware(['auth', 'session.valid', 'user.type:super_admin'])->prefix('dashboard/super-admin/zones')->name('dashboard.super-admin.zones.')->group(function () {
    Route::get('/', [ZoneController::class, 'index'])->name('index');
    Route::post('/', [ZoneController::class, 'store'])->name('store');
    Route::put('/{id}', [ZoneController::class, 'update'])->name('update');
    Route::delete('/{id}', [ZoneController::class, 'destroy'])->name('destroy');
});

// Super Admin Vouchers
Route::middleware(['auth', 'session.valid', 'user.type:super_admin'])->prefix('dashboard/super-admin/vouchers')->name('dashboard.super-admin.vouchers.')->group(function () {
    Route::get('/', [VoucherController::class, 'index'])->name('index');
    Route::post('/', [VoucherController::class, 'store'])->name('store');
    Route::put('/{id}', [VoucherController::class, 'update'])->name('update');
    Route::delete('/{id}', [VoucherController::class, 'destroy'])->name('destroy');
});

// Logistics Coordination: Agrivet store orders and products (Super Admin and Admin)
foreach (['super_admin' => 'super-admin', 'admin' => 'admin'] as $logisticsRole => $logisticsSegment) {
    Route::middleware(['auth', 'session.valid', "user.type:{$logisticsRole}"])
        ->prefix("dashboard/{$logisticsSegment}/logistics")
        ->name("dashboard.{$logisticsSegment}.logistics.")
        ->group(function () {
            Route::get('/', [LogisticsCoordinationController::class, 'orders'])->name('orders');
            Route::get('/products', [LogisticsCoordinationController::class, 'products'])->name('products');
            Route::patch('/orders/{orderId}/accept', [LogisticsCoordinationController::class, 'acceptOrder'])->whereNumber('orderId')->name('orders.accept');
            Route::patch('/orders/{orderId}/decline', [LogisticsCoordinationController::class, 'declineOrder'])->whereNumber('orderId')->name('orders.decline');
            Route::patch('/orders/{orderId}/ready', [LogisticsCoordinationController::class, 'markOrderReady'])->whereNumber('orderId')->name('orders.ready');
            Route::patch('/orders/{orderId}/done-store-pickup', [LogisticsCoordinationController::class, 'doneStorePickup'])->whereNumber('orderId')->name('orders.done-store-pickup');
            Route::patch('/orders/{orderId}/items/{orderItemId}/done-preparing', [LogisticsCoordinationController::class, 'donePreparingItem'])
                ->whereNumber(['orderId', 'orderItemId'])
                ->name('orders.items.done-preparing');
        });
}

// Featured Section for the mobile app (Super Admin and Admin share one list)
foreach (['super_admin' => 'super-admin', 'admin' => 'admin'] as $featuredRole => $featuredSegment) {
    Route::middleware(['auth', 'session.valid', "user.type:{$featuredRole}"])
        ->prefix("dashboard/{$featuredSegment}/featured")
        ->name("dashboard.{$featuredSegment}.featured.")
        ->group(function () {
            Route::get('/', [FeaturedSectionController::class, 'index'])->name('index');
            Route::post('/', [FeaturedSectionController::class, 'store'])->name('store');
            Route::put('/reorder', [FeaturedSectionController::class, 'reorder'])->name('reorder');
            Route::patch('/{featuredEntry}/active', [FeaturedSectionController::class, 'toggle'])->whereNumber('featuredEntry')->name('toggle');
            Route::delete('/{featuredEntry}', [FeaturedSectionController::class, 'destroy'])->whereNumber('featuredEntry')->name('destroy');
        });
}

// Super Admin Support
Route::get('/dashboard/super-admin/support', [DashboardController::class, 'superAdminSupport'])
    ->middleware(['auth', 'session.valid', 'user.type:super_admin'])
    ->name('dashboard.super-admin.support');

// Super Admin APK Management
Route::middleware(['auth', 'session.valid', 'user.type:super_admin'])->prefix('dashboard/super-admin/apk-management')->group(function () {
    Route::get('/', [AppReleaseController::class, 'index'])->name('dashboard.super-admin.apk-management');
    Route::name('dashboard.super-admin.apk-management.releases.')->prefix('releases')->group(function () {
        Route::post('/', [AppReleaseController::class, 'store'])->name('store');
        Route::post('/{release}/publish', [AppReleaseController::class, 'publish'])->name('publish');
        Route::post('/{release}/archive', [AppReleaseController::class, 'archive'])->name('archive');
        Route::delete('/{release}', [AppReleaseController::class, 'destroy'])->name('destroy');
        Route::get('/{release}/download', [AppReleaseController::class, 'download'])->name('download');
    });
});

Route::middleware(['auth', 'session.valid', 'user.type:super_admin'])
    ->prefix('dashboard/super-admin/mobile-maintenance')->name('dashboard.super-admin.mobile-maintenance.')->group(function () {
        Route::get('/', [MobileMaintenanceController::class, 'index'])->name('index');
        Route::patch('/', [MobileMaintenanceController::class, 'update'])->name('update');
    });

Route::middleware(['auth', 'session.valid', 'user.type:owner_manager'])->prefix('dashboard/owner-manager')->name('dashboard.owner-manager.')->group(function () {
    Route::get('/', [DashboardController::class, 'ownerManager'])->name('index');
    Route::get('/farm', [DashboardController::class, 'ownerManagerFarm'])->name('farm');
    Route::get('/farm/gamefowls/request', [GamefowlCatalogController::class, 'ownerRequestForm'])->name('farm.gamefowls.request');
    Route::post('/farm/gamefowls/request', [GamefowlCatalogController::class, 'ownerRequestStore'])->name('farm.gamefowls.request.store');
    Route::post('/farm/gamefowls/listings', [DashboardController::class, 'ownerManagerStoreGamefowlListing'])->name('farm.gamefowls.listings.store');
    Route::post('/farm/gamefowls/bundles', [DashboardController::class, 'ownerManagerStoreGamefowlBundle'])->name('farm.gamefowls.bundles.store');
    Route::put('/farm/gamefowls/listings/{id}', [DashboardController::class, 'ownerManagerUpdateGamefowlListing'])->name('farm.gamefowls.listings.update');
    Route::patch('/farm/gamefowls/listings/{id}/status', [DashboardController::class, 'ownerManagerUpdateGamefowlListingStatus'])->name('farm.gamefowls.listings.status');
    Route::put('/farm', [DashboardController::class, 'ownerManagerUpdateFarm'])->name('farm.update');
    Route::patch('/farm/status', [DashboardController::class, 'ownerManagerUpdateFarmStatus'])->name('farm.status');
    Route::post('/farm/cover', [DashboardController::class, 'ownerManagerUpdateFarmCover'])->name('farm.cover');
    Route::post('/branding', [DashboardController::class, 'ownerManagerUpdateBranding'])->name('branding');
    Route::get('/stores', [DashboardController::class, 'ownerManagerStores'])->name('stores');
    Route::post('/stores', [DashboardController::class, 'ownerManagerStoreShop'])->name('stores.store');
    Route::get('/stores/{shopId}/store-information', [DashboardController::class, 'ownerManagerStoreInformation'])->name('stores.store-information');
    Route::get('/stores/{shopId}/income', [DashboardController::class, 'ownerManagerStoreIncome'])->name('stores.income');
    Route::put('/stores/{shopId}', [DashboardController::class, 'ownerManagerUpdateShop'])->name('stores.update');
    Route::delete('/stores/{shopId}', [DashboardController::class, 'ownerManagerRemoveShop'])->name('stores.destroy');
    Route::post('/stores/{shopId}/reactivate', [DashboardController::class, 'ownerManagerReactivateShop'])->name('stores.reactivate');
    Route::post('/stores/{shopId}/cover-photo', [DashboardController::class, 'ownerManagerUpdateShopCoverPhoto'])->name('stores.cover-photo');
    Route::post('/stores/{shopId}/listings', [DashboardController::class, 'ownerManagerStoreShopListing'])->name('stores.listings.store');
    Route::put('/stores/{shopId}/listings/{itemId}', [DashboardController::class, 'ownerManagerUpdateShopListing'])->name('stores.listings.update');
    Route::post('/stores/{shopId}/bundles', [DashboardController::class, 'ownerManagerStoreShopBundle'])->name('stores.bundles.store');
    Route::get('/stores/{shopId}/products/create', [DashboardController::class, 'ownerManagerProductsCreate'])->name('stores.products.create');
    Route::post('/stores/{shopId}/product-catalog', [DashboardController::class, 'ownerManagerProductCatalogStore'])->name('stores.product-catalog.store');
    Route::post('/stores/{shopId}/vendors/{vendorId}/reassign', [DashboardController::class, 'ownerManagerReassignVendor'])->name('stores.vendors.reassign');
    Route::patch('/stores/{shopId}/vendors/{vendorId}/status', [DashboardController::class, 'ownerManagerUpdateVendorStatus'])->name('stores.vendors.status');
    Route::get('/vendor-registration', [UserController::class, 'vendorRegistration'])->name('vendor-registration');
    Route::post('/stores/{shopId}/vendors', [DashboardController::class, 'ownerManagerStoreVendor'])->name('stores.vendors.store');
    Route::get('/orders', [DashboardController::class, 'ownerManagerOrders'])->name('orders');
    Route::get('/messages', [ShopMessageController::class, 'ownerManagerIndex'])->name('messages');
    Route::get('/messages/products', [ShopMessageController::class, 'farmProducts'])->name('messages.inbox.products');
    Route::post('/messages/{conversationId}', [ShopMessageController::class, 'farmSend'])->name('messages.inbox.send');
    Route::post('/messages/{conversationId}/read', [ShopMessageController::class, 'farmMarkRead'])
        ->whereNumber('conversationId')
        ->name('messages.inbox.read');
    Route::get('/messages/{shopId}', [ShopMessageController::class, 'ownerManagerBranch'])->name('messages.branch');
    Route::get('/messages/{shopId}/products', [ShopMessageController::class, 'ownerManagerProducts'])->name('messages.products');
    Route::get('/messages/{shopId}/{conversationId}', [ShopMessageController::class, 'ownerManagerConversation'])->name('messages.conversation');
    Route::post('/messages/{shopId}/{conversationId}', [ShopMessageController::class, 'ownerManagerSend'])
        ->whereNumber(['shopId', 'conversationId'])
        ->name('messages.send');
    Route::post('/messages/{shopId}/{conversationId}/read', [ShopMessageController::class, 'ownerManagerMarkRead'])
        ->whereNumber(['shopId', 'conversationId'])
        ->name('messages.read');
    Route::get('/payout-records', [PayoutRecordController::class, 'index'])->name('payout-records');
    Route::get('/support', [DashboardController::class, 'ownerManagerSupport'])->name('support');
    Route::post('/support/tickets', [SupportTicketController::class, 'store'])->name('support.tickets.store');
    Route::post('/support/tickets/{id}/reply', [SupportTicketController::class, 'vendorReply'])->name('support.tickets.reply');
    Route::patch('/support/tickets/{id}/accept', [SupportTicketController::class, 'vendorAccept'])->name('support.tickets.accept');
    Route::post('/support/tickets/{id}/reopen', [SupportTicketController::class, 'vendorReopen'])->name('support.tickets.reopen');
    Route::patch('/orders/{orderId}/confirm', [DashboardController::class, 'ownerManagerConfirmFarmOrder'])->name('orders.confirm');
    Route::patch('/orders/{orderId}/done-preparing', [DashboardController::class, 'ownerManagerDonePreparingFarmOrder'])->name('orders.done-preparing');
    Route::patch('/orders/{orderId}/ready-for-pickup', [DashboardController::class, 'ownerManagerReadyForPickupFarmOrder'])->name('orders.ready-for-pickup');
    Route::patch('/orders/{orderId}/accept', [DashboardController::class, 'ownerManagerAcceptOrder'])->name('orders.accept');
    Route::patch('/orders/{orderId}/decline', [DashboardController::class, 'ownerManagerDeclineOrder'])->name('orders.decline');
    Route::patch('/orders/{orderId}/ready', [DashboardController::class, 'ownerManagerMarkOrderReady'])->name('orders.ready');
    Route::patch('/orders/{orderId}/done-store-pickup', [DashboardController::class, 'ownerManagerDoneStorePickup'])->name('orders.done-store-pickup');
    Route::patch('/orders/{orderId}/items/{orderItemId}/done-preparing', [DashboardController::class, 'ownerManagerDonePreparingItem'])->name('orders.items.done-preparing');
});

Route::get('/dashboard/admin', [DashboardController::class, 'admin'])
    ->middleware(['auth', 'session.valid', 'user.type:admin'])->name('dashboard.admin');

Route::middleware(['auth', 'session.valid', 'user.type:admin'])
    ->prefix('dashboard/admin/selling-options')
    ->controller(\App\Http\Controllers\SellingOptionController::class)
    ->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::put('/{sellingOption}', 'update');
        Route::delete('/{sellingOption}', 'destroy');
    });

Route::get('/dashboard/admin/products/create', [SuperAdminProductController::class, 'create'])
    ->middleware(['auth', 'session.valid', 'user.type:admin'])
    ->name('dashboard.admin.products.create');

Route::post('/dashboard/admin/products', [SuperAdminProductController::class, 'store'])
    ->middleware(['auth', 'session.valid', 'user.type:admin'])
    ->name('dashboard.admin.products.store');

Route::get('/dashboard/admin/products', [SuperAdminProductController::class, 'index'])
    ->middleware(['auth', 'session.valid', 'user.type:admin'])
    ->name('dashboard.admin.products');

Route::get('/dashboard/admin/products/inactive', [SuperAdminProductController::class, 'inactive'])
    ->middleware(['auth', 'session.valid', 'user.type:admin'])
    ->name('dashboard.admin.products.inactive');

Route::get('/dashboard/admin/product-requests', [ProductCatalogRequestController::class, 'index'])
    ->middleware(['auth', 'session.valid', 'user.type:admin'])
    ->name('dashboard.admin.product-requests');

Route::post('/dashboard/admin/product-requests/{id}/approve', [ProductCatalogRequestController::class, 'approve'])
    ->middleware(['auth', 'session.valid', 'user.type:admin'])
    ->name('dashboard.admin.product-requests.approve');

Route::post('/dashboard/admin/product-requests/{id}/reject', [ProductCatalogRequestController::class, 'reject'])
    ->middleware(['auth', 'session.valid', 'user.type:admin'])
    ->name('dashboard.admin.product-requests.reject');

Route::get('/dashboard/admin/products/{id}/edit', [SuperAdminProductController::class, 'edit'])
    ->middleware(['auth', 'session.valid', 'user.type:admin'])
    ->name('dashboard.admin.products.edit');

Route::put('/dashboard/admin/products/{id}', [SuperAdminProductController::class, 'update'])
    ->middleware(['auth', 'session.valid', 'user.type:admin'])
    ->name('dashboard.admin.products.update');

Route::patch('/dashboard/admin/products/{id}/status', [SuperAdminProductController::class, 'updateStatus'])
    ->middleware(['auth', 'session.valid', 'user.type:admin'])
    ->name('dashboard.admin.products.status');

Route::delete('/dashboard/admin/products/{id}', [SuperAdminProductController::class, 'destroy'])
    ->middleware(['auth', 'session.valid', 'user.type:admin'])
    ->name('dashboard.admin.products.destroy');

Route::get('/dashboard/admin/products/{id}', [SuperAdminProductController::class, 'show'])
    ->middleware(['auth', 'session.valid', 'user.type:admin'])
    ->name('dashboard.admin.products.show');

// Admin User Management Routes
Route::middleware(['auth', 'session.valid', 'user.type:admin'])->prefix('dashboard/admin/users')->name('dashboard.admin.users.')->group(function () {
    Route::get('/', [UserController::class, 'index'])->name('index');
    Route::get('/vendor-registration', [UserController::class, 'vendorRegistration'])->name('vendor-registration');
    Route::get('/veterinarian-registration', [UserController::class, 'veterinarianRegistration'])->name('veterinarian-registration');
    Route::get('/rider-registration', [UserController::class, 'riderRegistration'])->name('rider-registration');
    Route::get('/shipping-partner-registration', [UserController::class, 'shippingPartnerRegistration'])->name('shipping-partner-registration');
    Route::get('/breeder-registration', [BreederController::class, 'create'])->name('breeder-registration');
    Route::post('/breeder-registration', [BreederController::class, 'store'])->name('breeder-registration.store');
    Route::post('/', [UserController::class, 'store'])->name('store');
    Route::put('/{id}', [UserController::class, 'update'])->name('update');
    Route::delete('/{id}', [UserController::class, 'deactivate'])->name('deactivate');
});

// Admin Agrivet Management Routes
Route::middleware(['auth', 'session.valid', 'user.type:admin'])->prefix('dashboard/admin/agrivets')->name('dashboard.admin.agrivets.')->group(function () {
    Route::get('/', [AgrivetController::class, 'index'])->name('index');
    Route::get('/create', [AgrivetController::class, 'create'])->name('create');
    Route::post('/setup-wizard', [AgrivetController::class, 'storeSetupWizard'])->name('setup-wizard.store');
    Route::post('/', [AgrivetController::class, 'store'])->name('store');
    
    // Shop Routes (must come before /{id} routes)
    Route::get('/{id}/shops', [AgrivetController::class, 'showShops'])->name('shops.index');
    Route::post('/{id}/shops', [AgrivetController::class, 'storeShop'])->name('shops.store');
    Route::put('/{id}/shops/{shopId}', [AgrivetController::class, 'updateShop'])->name('shops.update');
    Route::delete('/{id}/shops/{shopId}', [AgrivetController::class, 'removeShop'])->name('shops.remove');
    Route::post('/{id}/shops/{shopId}/reactivate', [AgrivetController::class, 'reactivateShop'])->name('shops.reactivate');
    Route::get('/{id}/shops/{shopId}/store-information', [AgrivetController::class, 'showStoreInformation'])->name('shops.store-information');
    Route::post('/{id}/shops/{shopId}/cover-photo', [AgrivetController::class, 'updateShopCoverPhoto'])->name('shops.cover-photo');

    // Shop Vendors Routes
    Route::get('/{id}/shops/{shopId}/vendors', [AgrivetController::class, 'showVendors'])->name('shops.vendors.index');
    Route::post('/{id}/shops/{shopId}/vendors', [AgrivetController::class, 'storeVendor'])->name('shops.vendors.store');
    Route::put('/{id}/shops/{shopId}/vendors/{vendorId}', [AgrivetController::class, 'updateVendor'])->name('shops.vendors.update');
    Route::delete('/{id}/shops/{shopId}/vendors/{vendorId}', [AgrivetController::class, 'removeVendor'])->name('shops.vendors.remove');
    Route::post('/{id}/shops/{shopId}/vendors/add-existing', [AgrivetController::class, 'addExistingVendor'])->name('shops.vendors.add-existing');
    Route::post('/{id}/shops/{shopId}/vendors/{vendorId}/reassign', [AgrivetController::class, 'reassignVendor'])->name('shops.vendors.reassign');
    Route::patch('/{id}/shops/{shopId}/vendors/{vendorId}/status', [AgrivetController::class, 'updateVendorStatus'])->name('shops.vendors.status');

    Route::get('/{id}', [AgrivetController::class, 'show'])->whereNumber('id')->name('show');
    Route::put('/{id}', [AgrivetController::class, 'update'])->name('update');
    Route::delete('/{id}', [AgrivetController::class, 'destroy'])->name('destroy');
});

// Admin Farm Management Routes
Route::middleware(['auth', 'session.valid', 'user.type:admin'])->prefix('dashboard/admin/shipping-partners')->name('dashboard.admin.shipping-partners.')->group(function () {
    Route::get('/', [ShippingPartnerController::class, 'index'])->name('index');
    Route::post('/{id}/users', [ShippingPartnerController::class, 'storeUser'])->name('users.store');
    Route::post('/{id}/users/add-existing', [ShippingPartnerController::class, 'addExistingUser'])->name('users.add-existing');
    Route::put('/{id}', [ShippingPartnerController::class, 'update'])->name('update');
    Route::delete('/{id}', [ShippingPartnerController::class, 'destroy'])->name('destroy');
    Route::get('/{id}', [ShippingPartnerController::class, 'show'])->name('show');
});

Route::middleware(['auth', 'session.valid', 'user.type:admin'])->prefix('dashboard/admin/farms')->name('dashboard.admin.farms.')->group(function () {
    Route::get('/', [FarmController::class, 'index'])->name('index');
    Route::get('/create', [FarmController::class, 'create'])->name('create');
    Route::post('/setup-wizard', [FarmController::class, 'storeSetupWizard'])->name('setup-wizard.store');
    Route::get('/{id}', [FarmController::class, 'show'])->whereNumber('id')->name('show');
    Route::put('/{id}', [FarmController::class, 'update'])->name('update');
    Route::delete('/{id}', [FarmController::class, 'destroy'])->name('destroy');
});

// Admin Category Management Routes
Route::middleware(['auth', 'session.valid', 'user.type:admin'])->prefix('dashboard/admin/categories')->name('dashboard.admin.categories.')->group(function () {
    Route::get('/', [CategoryController::class, 'dashboardIndex'])->name('index');
    Route::post('/', [CategoryController::class, 'store'])->name('store');
    Route::get('/{id}/rate-history', [CategoryController::class, 'rateHistory'])->name('rate-history');
    Route::put('/{id}', [CategoryController::class, 'update'])->name('update');
    Route::delete('/{id}', [CategoryController::class, 'destroy'])->name('destroy');
});

// Admin Sub-Category Management Routes
Route::middleware(['auth', 'session.valid', 'user.type:admin'])->prefix('dashboard/admin/sub-categories')->name('dashboard.admin.sub-categories.')->group(function () {
    Route::get('/', [SubCategoryController::class, 'dashboardIndex'])->name('index');
    Route::post('/', [SubCategoryController::class, 'store'])->name('store');
    Route::put('/{id}', [SubCategoryController::class, 'update'])->name('update');
    Route::delete('/{id}', [SubCategoryController::class, 'destroy'])->name('destroy');
});

// Admin Activity Logs (audit trail)
Route::middleware(['auth', 'session.valid', 'user.type:admin'])->prefix('dashboard/admin/activity-logs')->name('dashboard.admin.activity-logs.')->group(function () {
    Route::get('/', [ActivityLogController::class, 'index'])->name('index');
    Route::get('/{id}', [ActivityLogController::class, 'show'])->name('show');
});

Route::get('/dashboard/admin/refunds', [RefundController::class, 'index'])
    ->middleware(['auth', 'session.valid', 'user.type:admin'])
    ->name('dashboard.admin.refunds');
Route::post('/dashboard/admin/refunds/{refund}/refunded', [RefundController::class, 'markRefunded'])
    ->middleware(['auth', 'session.valid', 'user.type:admin'])
    ->name('dashboard.admin.refunds.refunded');

Route::get('/dashboard/admin/payout-records', [PayoutRecordController::class, 'index'])
    ->middleware(['auth', 'session.valid', 'user.type:admin'])
    ->name('dashboard.admin.payout-records');
Route::post('/dashboard/admin/payout-records/run', [PayoutRecordController::class, 'run'])
    ->middleware(['auth', 'session.valid', 'user.type:admin'])
    ->name('dashboard.admin.payout-records.run');
Route::post('/dashboard/admin/payout-records/done', [PayoutRecordController::class, 'markDone'])
    ->middleware(['auth', 'session.valid', 'user.type:admin'])
    ->name('dashboard.admin.payout-records.done');

// Admin Payment Methods
Route::middleware(['auth', 'session.valid', 'user.type:admin'])->prefix('dashboard/admin/payment-methods')->name('dashboard.admin.payment-methods.')->group(function () {
    Route::get('/', [PaymentMethodController::class, 'index'])->name('index');
    Route::post('/', [PaymentMethodController::class, 'store'])->name('store');
    Route::put('/{id}', [PaymentMethodController::class, 'update'])->name('update');
    Route::delete('/{id}', [PaymentMethodController::class, 'destroy'])->name('destroy');
});

// Admin Contact Messages
Route::middleware(['auth', 'session.valid', 'user.type:admin'])->prefix('dashboard/admin/contact-messages')->name('dashboard.admin.contact-messages.')->group(function () {
    Route::get('/', [ContactMessageController::class, 'index'])->name('index');
    Route::post('/', [ContactMessageController::class, 'store'])->name('store');
    Route::put('/{id}/read', [ContactMessageController::class, 'markAsRead'])->name('mark-as-read');
    Route::put('/{id}', [ContactMessageController::class, 'update'])->name('update');
    Route::delete('/{id}', [ContactMessageController::class, 'destroy'])->name('destroy');
});

// Admin Delivery Methods
Route::middleware(['auth', 'session.valid', 'user.type:admin'])->prefix('dashboard/admin/delivery-methods')->name('dashboard.admin.delivery-methods.')->group(function () {
    Route::get('/', [DeliveryMethodController::class, 'index'])->name('index');
    Route::post('/', [DeliveryMethodController::class, 'store'])->name('store');
    Route::put('/{id}', [DeliveryMethodController::class, 'update'])->name('update');
    Route::delete('/{id}', [DeliveryMethodController::class, 'destroy'])->name('destroy');
});

// Admin Delivery Revenue Settings
Route::middleware(['auth', 'session.valid', 'user.type:admin'])->prefix('dashboard/admin/delivery-revenue-settings')->name('dashboard.admin.delivery-revenue-settings.')->group(function () {
    Route::get('/', [DeliveryRevenueSettingController::class, 'index'])->name('index');
    Route::post('/', [DeliveryRevenueSettingController::class, 'store'])->name('store');
    Route::put('/{id}', [DeliveryRevenueSettingController::class, 'update'])->name('update');
    Route::post('/{id}/activate', [DeliveryRevenueSettingController::class, 'activate'])->name('activate');
    Route::delete('/{id}', [DeliveryRevenueSettingController::class, 'destroy'])->name('destroy');
});

// Admin Districts
Route::middleware(['auth', 'session.valid', 'user.type:admin'])->prefix('dashboard/admin/districts')->name('dashboard.admin.districts.')->group(function () {
    Route::get('/', [DistrictController::class, 'index'])->name('index');
    Route::post('/', [DistrictController::class, 'store'])->name('store');
    Route::put('/{id}', [DistrictController::class, 'update'])->name('update');
    Route::delete('/{id}', [DistrictController::class, 'destroy'])->name('destroy');
});

// Admin Zones
Route::middleware(['auth', 'session.valid', 'user.type:admin'])->prefix('dashboard/admin/zones')->name('dashboard.admin.zones.')->group(function () {
    Route::get('/', [ZoneController::class, 'index'])->name('index');
    Route::post('/', [ZoneController::class, 'store'])->name('store');
    Route::put('/{id}', [ZoneController::class, 'update'])->name('update');
    Route::delete('/{id}', [ZoneController::class, 'destroy'])->name('destroy');
});

// Admin Vouchers
Route::middleware(['auth', 'session.valid', 'user.type:admin'])->prefix('dashboard/admin/vouchers')->name('dashboard.admin.vouchers.')->group(function () {
    Route::get('/', [VoucherController::class, 'index'])->name('index');
    Route::post('/', [VoucherController::class, 'store'])->name('store');
    Route::put('/{id}', [VoucherController::class, 'update'])->name('update');
    Route::delete('/{id}', [VoucherController::class, 'destroy'])->name('destroy');
});

// Admin Support
Route::middleware(['auth', 'session.valid', 'user.type:admin'])->prefix('dashboard/admin/support')->name('dashboard.admin.support.')->group(function () {
    Route::get('/', [DashboardController::class, 'adminSupport'])->name('index');
    Route::patch('/{id}/accept', [SupportTicketController::class, 'adminAccept'])->name('accept');
    Route::patch('/{id}/progress', [SupportTicketController::class, 'adminProgress'])->name('progress');
    Route::post('/{id}/messages', [SupportTicketController::class, 'adminMessage'])->name('messages.store');
});

Route::get('/dashboard/vendor', [VendorController::class, 'index'])
    ->middleware(['auth', 'session.valid', 'user.type:vendor'])
    ->name('dashboard.vendor');

Route::post('/dashboard/vendor/shop-listings', [VendorController::class, 'storeShopListing'])
    ->middleware(['auth', 'session.valid', 'user.type:vendor'])
    ->name('dashboard.vendor.shop-listings.store');
Route::put('/dashboard/vendor/shop-listings/{itemId}', [VendorController::class, 'updateShopListing'])
    ->middleware(['auth', 'session.valid', 'user.type:vendor'])
    ->name('dashboard.vendor.shop-listings.update');

Route::post('/dashboard/vendor/shop-bundles', [VendorController::class, 'storeShopBundle'])
    ->middleware(['auth', 'session.valid', 'user.type:vendor'])
    ->name('dashboard.vendor.shop-bundles.store');

// Vendor Management Routes
Route::middleware(['auth', 'session.valid', 'user.type:vendor'])->prefix('dashboard/vendor')->name('dashboard.vendor.')->group(function () {
    // Store Management
    Route::get('/store', [VendorController::class, 'storeIndex'])->name('store.index');
    Route::post('/store', [VendorController::class, 'storeUpdate'])->name('store.update');
    
    // Products
    Route::get('/products', [VendorController::class, 'productsIndex'])->name('products.index');
    Route::get('/products/create', [VendorController::class, 'productsCreate'])->name('products.create');
    Route::post('/product-catalog', [VendorController::class, 'productCatalogStore'])->name('product-catalog.store');
    Route::post('/products', [VendorController::class, 'productsStore'])->name('products.store');
    Route::put('/products/{id}', [VendorController::class, 'productsUpdate'])->name('products.update');
    Route::delete('/products/{id}', [VendorController::class, 'productsDestroy'])->name('products.destroy');
    
    // Inventory
    Route::get('/inventory', [VendorController::class, 'inventoryIndex'])->name('inventory.index');
    Route::put('/inventory/{id}', [VendorController::class, 'inventoryUpdate'])->name('inventory.update');
    
    // Orders
    Route::get('/orders', [VendorController::class, 'ordersIndex'])->name('orders.index');
    Route::get('/messages', [ShopMessageController::class, 'vendorIndex'])->name('messages');
    Route::get('/messages/products', [ShopMessageController::class, 'vendorProducts'])->name('messages.products');
    Route::get('/messages/{conversationId}', [ShopMessageController::class, 'vendorConversation'])->name('messages.conversation');
    Route::post('/messages/{conversationId}', [ShopMessageController::class, 'vendorSend'])->name('messages.send');
    Route::post('/messages/{conversationId}/read', [ShopMessageController::class, 'vendorMarkRead'])
        ->whereNumber('conversationId')
        ->name('messages.read');
    Route::get('/support', [VendorController::class, 'support'])->name('support');
    Route::post('/support/tickets', [SupportTicketController::class, 'store'])->name('support.tickets.store');
    Route::post('/support/tickets/{id}/reply', [SupportTicketController::class, 'vendorReply'])->name('support.tickets.reply');
    Route::patch('/support/tickets/{id}/accept', [SupportTicketController::class, 'vendorAccept'])->name('support.tickets.accept');
    Route::post('/support/tickets/{id}/reopen', [SupportTicketController::class, 'vendorReopen'])->name('support.tickets.reopen');
    Route::get('/orders/{orderId}/items', [VendorController::class, 'orderItemsIndex'])->name('orders.items.index');
    Route::put('/orders/{id}', [VendorController::class, 'ordersUpdate'])->name('orders.update');

    // Store-scoped order management (vendor's assigned shop only)
    Route::patch('/stores/{shopId}/orders/{orderId}/accept', [VendorController::class, 'storeOrderAccept'])->name('stores.orders.accept');
    Route::patch('/stores/{shopId}/orders/{orderId}/decline', [VendorController::class, 'storeOrderDecline'])->name('stores.orders.decline');
    Route::patch('/stores/{shopId}/orders/{orderId}/ready', [VendorController::class, 'storeOrderReady'])->name('stores.orders.ready');
    Route::patch('/stores/{shopId}/orders/{orderId}/done-store-pickup', [VendorController::class, 'storeOrderDoneStorePickup'])->name('stores.orders.done-store-pickup');
    Route::patch('/stores/{shopId}/orders/{orderId}/items/{orderItemId}/done-preparing', [VendorController::class, 'storeOrderDonePreparingItem'])->name('stores.orders.items.done-preparing');
    
    // Payouts
    Route::get('/payouts', [VendorController::class, 'payoutsIndex'])->name('payouts.index');
    Route::get('/payout-records', [PayoutRecordController::class, 'index'])->name('payout-records');
    
    // Promotions
    Route::get('/promotions', [VendorController::class, 'promotionsIndex'])->name('promotions.index');
    Route::post('/promotions', [VendorController::class, 'promotionsStore'])->name('promotions.store');
    Route::put('/promotions/{id}', [VendorController::class, 'promotionsUpdate'])->name('promotions.update');
    Route::delete('/promotions/{id}', [VendorController::class, 'promotionsDestroy'])->name('promotions.destroy');
    
    // Product Images (Stock)
    Route::get('/product-images', [ProductImageController::class, 'index'])->name('product-images.index');
    Route::post('/product-images', [ProductImageController::class, 'store'])->name('product-images.store');
    Route::put('/product-images/{id}', [ProductImageController::class, 'update'])->name('product-images.update');
    Route::delete('/product-images/{id}', [ProductImageController::class, 'destroy'])->name('product-images.destroy');
    Route::get('/product-images/active', [ProductImageController::class, 'getActiveImages'])->name('product-images.active');
});

Route::get('/dashboard/veterinarian', function () {
    return Inertia::render('Dashboard/VeterinarianDashboard');
})->middleware(['auth', 'session.valid', 'user.type:veterinarian'])->name('dashboard.veterinarian');

Route::middleware(['auth', 'session.valid', 'user.type:shipping_partner'])->prefix('dashboard/shipping-partner')->name('dashboard.shipping-partner.')->group(function () {
    Route::get('/', [ShippingPartnerDashboardController::class, 'index'])->name('index');
    Route::post('/orders/{orderId}/schedule', [ShippingPartnerDashboardController::class, 'schedule'])->whereNumber('orderId')->name('schedule');
    Route::post('/orders/{orderId}/pickup', [ShippingPartnerDashboardController::class, 'pickup'])->whereNumber('orderId')->name('pickup');
    Route::post('/orders/{orderId}/deliver', [ShippingPartnerDashboardController::class, 'deliver'])->whereNumber('orderId')->name('deliver');
});

// Legacy dashboard route - redirect to user's specific dashboard
Route::get('/dashboard', function () {
    $dashboard = auth()->user()?->getWebDashboardUrl();

    return redirect($dashboard ?? '/login');
})->middleware(['auth', 'session.valid']);
