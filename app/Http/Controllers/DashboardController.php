<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CreatesProductCatalogEntry;
use App\Http\Controllers\Concerns\ManagesShopOrders;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Farm;
use App\Models\FarmGamefowlListing;
use App\Models\FarmOrder;
use App\Models\GamefowlCatalog;
use App\Services\FarmOrderService;
use App\Models\ProductCatalog;
use App\Models\SubCategory;
use App\Models\Zone;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpException;

class DashboardController extends Controller
{
    use CreatesProductCatalogEntry;
    use ManagesShopOrders;

    public function superAdmin()
    {
        return Inertia::render('Dashboard/SuperAdminDashboard', [
            'insights' => $this->platformInsights(includeSuperAdmins: true),
        ]);
    }

    public function ownerManager(Request $request)
    {
        $user = auth()->user();
        $agrivet = $user->managedAgrivet;
        $farm = $this->ownerManagerFarmPayload($user);
        $period = $this->ownerManagerPeriod($request);

        if (! $agrivet) {
            return Inertia::render('Dashboard/OwnerManagerDashboard', [
                'agrivet' => null,
                'farm' => $farm,
                'shops' => [],
                'stats' => $this->emptyOwnerManagerStats($period),
                'period' => $period,
            ]);
        }

        $shops = $agrivet->shops;
        $shopIds = $shops->pluck('id')->toArray();

        if (empty($shopIds)) {
            return Inertia::render('Dashboard/OwnerManagerDashboard', [
                'agrivet' => $agrivet,
                'farm' => null,
                'shops' => [],
                'stats' => $this->emptyOwnerManagerStats($period),
                'period' => $period,
            ]);
        }

        [$start, $end] = $this->ownerManagerPeriodRange($period);
        [$prevStart, $prevEnd] = $this->ownerManagerPreviousPeriodRange($period);
        $deliveredItemStatusId = $this->deliveredItemStatusId();

        $currentMetrics = $this->ownerManagerKeyMetrics($shopIds, $deliveredItemStatusId, $start, $end);
        $previousMetrics = $this->ownerManagerKeyMetrics($shopIds, $deliveredItemStatusId, $prevStart, $prevEnd);

        $avgRating = $shops->avg('average_rating') ?? 0;

        $currentStoreMetrics = $this->ownerManagerShopMetricMap($shopIds, $start, $end);
        $previousStoreMetrics = $this->ownerManagerShopMetricMap($shopIds, $prevStart, $prevEnd);

        $storeStats = $shops->map(function ($shop) use ($currentStoreMetrics, $previousStoreMetrics) {
            $shopId = (int) $shop->id;
            $orders = (int) ($currentStoreMetrics['orders'][$shopId] ?? 0);
            $revenue = (float) ($currentStoreMetrics['revenue'][$shopId] ?? 0);
            $previousRevenue = (float) ($previousStoreMetrics['revenue'][$shopId] ?? 0);

            return [
                'id' => $shop->id,
                'shop_name' => $shop->shop_name,
                'shop_status' => $shop->shop_status,
                'average_rating' => $shop->average_rating,
                'orders' => $orders,
                'revenue' => $revenue,
                'wallet' => (float) ($shop->wallet_balance ?? 0),
                'growth' => $this->percentageChange($revenue, $previousRevenue),
            ];
        })->values()->toArray();

        $topProducts = $this->ownerManagerSalesItemsQuery($shopIds, $start, $end)
            ->join('items', 'order_items.item_id', '=', 'items.id')
            ->select(
                'items.item_name as name',
                DB::raw('COALESCE(SUM(order_items.quantity), 0) as quantity'),
                DB::raw('COALESCE(SUM(order_items.quantity * order_items.price_at_purchase - COALESCE(order_items.platform_fee, 0)), 0) as revenue'),
            )
            ->groupBy('items.id', 'items.item_name')
            ->orderByDesc('quantity')
            ->limit(10)
            ->get()
            ->map(fn ($p) => [
                'name' => $p->name,
                'quantity' => (int) $p->quantity,
                'revenue' => (float) $p->revenue,
            ])
            ->toArray();

        $customerRows = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->whereIn('order_items.shop_id', $shopIds)
            ->whereBetween('order_items.created_at', [$start, $end])
            ->select('orders.user_id', DB::raw('COUNT(DISTINCT orders.id) as order_count'))
            ->groupBy('orders.user_id')
            ->get();

        $totalCustomers = $customerRows->count();
        $returningCustomers = $customerRows->filter(fn ($c) => $c->order_count > 1)->count();
        $newCustomers = $totalCustomers - $returningCustomers;

        $topBuyers = DB::table('orders')
            ->join('order_items', 'orders.id', '=', 'order_items.order_id')
            ->join('users', 'orders.user_id', '=', 'users.id')
            ->join('user_details', 'users.user_detail_id', '=', 'user_details.id')
            ->whereIn('order_items.shop_id', $shopIds)
            ->whereBetween('order_items.created_at', [$start, $end])
            ->select(
                'orders.user_id',
                DB::raw("CONCAT(user_details.first_name, ' ', user_details.last_name) as name"),
                DB::raw('COUNT(DISTINCT orders.id) as total_orders'),
                DB::raw('COALESCE(SUM(order_items.quantity * order_items.price_at_purchase), 0) as total_spent'),
            )
            ->groupBy('orders.user_id', 'user_details.first_name', 'user_details.last_name')
            ->orderByDesc('total_spent')
            ->limit(10)
            ->get()
            ->map(fn ($b) => [
                'name' => $b->name,
                'total_orders' => (int) $b->total_orders,
                'total_spent' => (float) $b->total_spent,
            ])
            ->toArray();

        $revenueByCategory = $this->ownerManagerSalesItemsQuery($shopIds, $start, $end)
            ->join('items', 'order_items.item_id', '=', 'items.id')
            ->leftJoin('category', 'items.category', '=', 'category.id')
            ->select(
                DB::raw("COALESCE(category.category_name, 'Uncategorized') as category"),
                DB::raw('COALESCE(SUM(order_items.quantity * order_items.price_at_purchase - COALESCE(order_items.platform_fee, 0)), 0) as revenue'),
            )
            ->groupBy('category.id', 'category.category_name')
            ->orderByDesc('revenue')
            ->limit(5)
            ->get()
            ->map(fn ($row) => [
                'category' => $row->category,
                'revenue' => (float) $row->revenue,
            ])
            ->toArray();

        return Inertia::render('Dashboard/OwnerManagerDashboard', [
            'agrivet' => $agrivet,
            'farm' => null,
            'shops' => $shops,
            'period' => $period,
            'stats' => [
                'total_orders' => $currentMetrics['orders'],
                'items_sold' => $currentMetrics['items_sold'],
                'total_revenue' => $currentMetrics['revenue'],
                'average_rating' => round((float) $avgRating, 1),
                'store_stats' => $storeStats,
                'top_products' => $topProducts,
                'new_customers' => $newCustomers,
                'returning_customers' => $returningCustomers,
                'total_customers' => $totalCustomers,
                'top_buyers' => $topBuyers,
                'revenue_by_category' => $revenueByCategory,
                'comparison_label' => $this->ownerManagerComparisonLabel($period),
                'trends' => [
                    'total_orders' => $this->percentageChange($currentMetrics['orders'], $previousMetrics['orders']),
                    'items_sold' => $this->percentageChange($currentMetrics['items_sold'], $previousMetrics['items_sold']),
                    'total_revenue' => $this->percentageChange($currentMetrics['revenue'], $previousMetrics['revenue']),
                ],
            ],
        ]);
    }

    public function ownerManagerFarm()
    {
        $farm = $this->managedFarmOrRedirect();
        if ($farm instanceof \Illuminate\Http\RedirectResponse) {
            return $farm;
        }

        return Inertia::render('Dashboard/OwnerManagerFarm', [
            'farm' => $this->ownerManagerFarmPagePayload($farm),
            'catalog' => $this->ownerManagerGamefowlCatalog($farm),
            'listings' => $this->ownerManagerGamefowlListings($farm),
        ]);
    }

    public function ownerManagerStoreGamefowlListing(Request $request)
    {
        $farm = $this->managedFarmOrRedirect();
        if ($farm instanceof \Illuminate\Http\RedirectResponse) {
            return $farm;
        }

        $validated = $request->validate([
            'gamefowl_catalog_id' => [
                'required',
                'integer',
                Rule::unique('farm_gamefowl_listings', 'gamefowl_catalog_id')->where(
                    fn ($query) => $query->where('farm_id', $farm->id)->where('is_bundle', false)
                ),
            ],
            'price' => 'required|numeric|min:0',
            'selling_unit' => 'required|string|in:per bird,per head,per dozen,per pair,per trio',
            'stock' => 'required|integer|min:0',
            'release_option' => 'required|string|in:Set Release Date,Release Immediately',
            'release_date' => 'nullable|required_if:release_option,Set Release Date|date',
        ]);

        if ($this->catalogIdsRequestedByFarm($farm, [(int) $validated['gamefowl_catalog_id']]) === []) {
            return back()->withErrors([
                'gamefowl_catalog_id' => 'You can only add gamefowls this farm requested and that were approved.',
            ]);
        }

        $listing = FarmGamefowlListing::create([
            'farm_id' => $farm->id,
            'gamefowl_catalog_id' => $validated['gamefowl_catalog_id'],
            'price' => $validated['price'],
            'selling_unit' => $validated['selling_unit'],
            'stock' => $validated['stock'],
            'release_option' => $validated['release_option'],
            'release_date' => $validated['release_option'] === 'Set Release Date' ? $validated['release_date'] : null,
            'popularity' => 0,
            'status' => 'active',
        ]);

        ActivityLog::log('created', "Gamefowl listing added to {$farm->name}", $listing, null, $listing->toArray());

        return redirect('/dashboard/owner-manager/farm?tab=gamefowl')
            ->with('success', 'Gamefowl added to your farm list.');
    }

    public function ownerManagerStoreGamefowlBundle(Request $request)
    {
        $farm = $this->managedFarmOrRedirect();
        if ($farm instanceof \Illuminate\Http\RedirectResponse) {
            return $farm;
        }

        $validated = $request->validate([
            'bundle_name' => 'required|string|max:150',
            'bundle_type' => 'required|string|in:Pair,Trio,Quadruplet',
            'price' => 'required|numeric|min:0',
            'stock' => 'required|integer|min:0',
            'release_option' => 'required|string|in:Set Release Date,Release Immediately',
            'release_date' => 'nullable|required_if:release_option,Set Release Date|date',
            'stag_ids' => 'required|array',
            'stag_ids.*' => 'integer',
            'pullet_ids' => 'required|array',
            'pullet_ids.*' => 'integer',
            'bundle_image' => 'required|file|mimes:jpeg,jpg,png,webp|max:10240',
        ]);

        $expected = [
            'Pair' => ['stag' => 1, 'pullet' => 1, 'unit' => 'per pair'],
            'Trio' => ['stag' => 1, 'pullet' => 2, 'unit' => 'per trio'],
            'Quadruplet' => ['stag' => 1, 'pullet' => 3, 'unit' => 'per quadruplet'],
        ][$validated['bundle_type']];

        $stagIds = array_map('intval', $validated['stag_ids']);
        $pulletIds = array_map('intval', $validated['pullet_ids']);

        if (count($stagIds) !== count(array_unique($stagIds)) || count($pulletIds) !== count(array_unique($pulletIds))) {
            return back()->withErrors(['bundle' => 'Each gamefowl can only be selected once.']);
        }

        if (count($stagIds) !== $expected['stag'] || count($pulletIds) !== $expected['pullet']) {
            $pulletLabel = $expected['pullet'] === 1 ? 'pullet' : 'pullets';

            return back()->withErrors(['bundle' => "Select {$expected['stag']} stag and {$expected['pullet']} {$pulletLabel}."]);
        }

        if (array_intersect($stagIds, $pulletIds) !== []) {
            return back()->withErrors(['bundle' => 'A gamefowl cannot be both the stag and a pullet.']);
        }

        $duplicateName = FarmGamefowlListing::query()
            ->where('farm_id', $farm->id)
            ->where('is_bundle', true)
            ->where('bundle_name', $validated['bundle_name'])
            ->exists();

        if ($duplicateName) {
            return back()->withErrors(['bundle_name' => 'A bundle with this name already exists.']);
        }

        $ids = array_merge($stagIds, $pulletIds);
        $birds = GamefowlCatalog::query()
            ->where('status', GamefowlCatalog::STATUS_ACTIVE)
            ->requestedByFarm($farm->id)
            ->whereIn('id', $ids)
            ->get()
            ->keyBy(fn (GamefowlCatalog $gamefowl) => (int) $gamefowl->id);

        if ($birds->count() !== count($ids)) {
            return back()->withErrors(['bundle' => 'You can only bundle gamefowls this farm requested and that were approved.']);
        }

        foreach ($stagIds as $id) {
            if (! $this->gamefowlMatchesSex($birds->get($id), 'male')) {
                return back()->withErrors(['bundle' => 'The stag selection must be a male gamefowl.']);
            }
        }

        foreach ($pulletIds as $id) {
            if (! $this->gamefowlMatchesSex($birds->get($id), 'female')) {
                return back()->withErrors(['bundle' => 'Each pullet selection must be a female gamefowl.']);
            }
        }

        $bundleImage = $request->file('bundle_image')->store('farms/gamefowl-bundles', 'public');

        try {
            $listing = FarmGamefowlListing::create([
                'farm_id' => $farm->id,
                'gamefowl_catalog_id' => $stagIds[0],
                'is_bundle' => true,
                'bundle_name' => $validated['bundle_name'],
                'bundle_type' => $validated['bundle_type'],
                'bundle_catalog_ids' => $ids,
                'bundle_image' => $bundleImage,
                'price' => $validated['price'],
                'selling_unit' => $expected['unit'],
                'stock' => $validated['stock'],
                'release_option' => $validated['release_option'],
                'release_date' => $validated['release_option'] === 'Set Release Date' ? $validated['release_date'] : null,
                'popularity' => 0,
                'status' => 'active',
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($bundleImage);

            throw $exception;
        }

        ActivityLog::log('created', "Gamefowl bundle added to {$farm->name}", $listing, null, $listing->toArray());

        return redirect('/dashboard/owner-manager/farm?tab=gamefowl')
            ->with('success', 'Gamefowl bundle created.');
    }

    public function ownerManagerUpdateGamefowlListing(Request $request, $id)
    {
        $farm = $this->managedFarmOrRedirect();
        if ($farm instanceof \Illuminate\Http\RedirectResponse) {
            return $farm;
        }

        $listing = FarmGamefowlListing::query()
            ->where('farm_id', $farm->id)
            ->findOrFail($id);

        $validated = $request->validate([
            'price' => 'required|numeric|min:0',
            'selling_unit' => 'required|string|in:per bird,per head,per dozen,per pair,per trio,per quadruplet',
            'stock' => 'required|integer|min:0',
            'release_option' => 'required|string|in:Set Release Date,Release Immediately',
            'release_date' => 'nullable|required_if:release_option,Set Release Date|date',
        ]);

        $oldValues = DB::transaction(function () use ($listing, $validated) {
            $locked = FarmGamefowlListing::lockForUpdate()->findOrFail($listing->id);
            if ((int) $validated['stock'] < (int) $locked->reserved_stock) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'stock' => 'Stock cannot be reduced below the birds reserved for pending checkouts.',
                ]);
            }
            $old = $locked->toArray();
            $locked->update([
                'price' => $validated['price'],
                'selling_unit' => $validated['selling_unit'],
                'stock' => $validated['stock'],
                'release_option' => $validated['release_option'],
                'release_date' => $validated['release_option'] === 'Set Release Date' ? $validated['release_date'] : null,
            ]);

            return $old;
        });

        ActivityLog::log('updated', "Gamefowl listing updated for {$farm->name}", $listing, $oldValues, $listing->fresh()->toArray());

        return redirect('/dashboard/owner-manager/farm?tab=gamefowl')
            ->with('success', 'Gamefowl listing updated.');
    }

    public function ownerManagerUpdateGamefowlListingStatus(Request $request, $id)
    {
        $farm = $this->managedFarmOrRedirect();
        if ($farm instanceof \Illuminate\Http\RedirectResponse) {
            return $farm;
        }

        $validated = $request->validate([
            'status' => 'required|string|in:active,inactive',
        ]);

        $listing = FarmGamefowlListing::query()
            ->where('farm_id', $farm->id)
            ->findOrFail($id);

        if ($listing->status === 'removed' || ($validated['status'] === 'active' && ! $this->gamefowlListingCanBeSold($listing))) {
            return redirect('/dashboard/owner-manager/farm?tab=gamefowl')
                ->with('error', 'This gamefowl was removed from the catalog and can no longer be listed for sale.');
        }

        $listing->update(['status' => $validated['status']]);

        return redirect('/dashboard/owner-manager/farm?tab=gamefowl')
            ->with('success', $validated['status'] === 'active' ? 'Gamefowl listing activated.' : 'Gamefowl listing deactivated.');
    }

    public function ownerManagerUpdateFarm(Request $request)
    {
        $farm = $this->managedFarmOrRedirect();
        if ($farm instanceof \Illuminate\Http\RedirectResponse) {
            return $farm;
        }

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'contact_number' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:100',
            'province' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'bank_name' => 'nullable|string|max:150',
            'account_name' => 'nullable|string|max:150',
            'account_number' => 'nullable|string|max:50|regex:/^[0-9]+$/',
            'operating_days' => 'required|string|max:500',
            'opening_time' => 'required|string|max:10',
            'closing_time' => 'required|string|max:10',
        ]);

        $oldValues = $farm->toArray();
        $farm->update([
            'name' => $validated['name'],
            'contact_number' => $validated['contact_number'] ?? null,
            'address' => $validated['address'] ?? null,
            'city' => $validated['city'] ?? null,
            'province' => $validated['province'] ?? null,
            'postal_code' => $validated['postal_code'] ?? null,
            'latitude' => $request->filled('latitude') ? (float) $validated['latitude'] : null,
            'longitude' => $request->filled('longitude') ? (float) $validated['longitude'] : null,
            'bank_name' => $validated['bank_name'] ?? null,
            'account_name' => $validated['account_name'] ?? null,
            'account_number' => $validated['account_number'] ?? null,
            'operating_days' => $validated['operating_days'],
            'operating_hours' => $validated['opening_time'].' - '.$validated['closing_time'],
        ]);

        ActivityLog::log('updated', "Farm updated: {$farm->name}", $farm, $oldValues, $farm->fresh()->toArray());

        return redirect()->route('dashboard.owner-manager.farm')
            ->with('success', 'Farm information updated.');
    }

    public function ownerManagerUpdateFarmStatus(Request $request)
    {
        $farm = $this->managedFarmOrRedirect();
        if ($farm instanceof \Illuminate\Http\RedirectResponse) {
            return $farm;
        }

        $validated = $request->validate([
            'status' => 'required|string|in:active,inactive',
        ]);

        $farm->update(['status' => $validated['status']]);

        return redirect()->route('dashboard.owner-manager.farm')
            ->with('success', $validated['status'] === 'active' ? 'Farm is now active.' : 'Farm is now inactive.');
    }

    public function ownerManagerUpdateFarmCover(Request $request)
    {
        $farm = $this->managedFarmOrRedirect();
        if ($farm instanceof \Illuminate\Http\RedirectResponse) {
            return $farm;
        }

        $request->validate([
            'cover_image' => 'required|file|mimes:jpeg,jpg,png,webp|max:10240',
        ]);

        $path = $request->file('cover_image')->store('farms/covers', 'public');
        $farm->update(['cover_url' => $path]);

        return redirect()->route('dashboard.owner-manager.farm')
            ->with('success', 'Cover photo updated.');
    }

    /**
     * @return Farm|\Illuminate\Http\RedirectResponse
     */
    private function managedFarmOrRedirect()
    {
        $user = auth()->user();
        $farm = $user->managedFarm;

        if (! $farm || $user->managedAgrivet) {
            return redirect()->route('dashboard.owner-manager.stores');
        }

        return $farm;
    }

    /**
     * @return array<string, mixed>
     */
    private function ownerManagerFarmPagePayload(Farm $farm): array
    {
        $permitUrl = $farm->permit_url;

        return [
            'id' => $farm->id,
            'name' => $farm->name,
            'owner_name' => $farm->owner_name,
            'contact_number' => $farm->contact_number,
            'address' => $farm->address,
            'city' => $farm->city,
            'province' => $farm->province,
            'postal_code' => $farm->postal_code,
            'latitude' => $farm->latitude,
            'longitude' => $farm->longitude,
            'cover_url' => $farm->cover_url,
            'banner_url' => $farm->banner_url,
            'permit_url' => $permitUrl,
            'permit_is_pdf' => is_string($permitUrl) && str_ends_with(strtolower($permitUrl), '.pdf'),
            'operating_days' => $farm->operating_days,
            'operating_hours' => $farm->operating_hours,
            'bank_name' => $farm->bank_name,
            'account_name' => $farm->account_name,
            'account_number' => $farm->account_number,
            'status' => $farm->status,
        ];
    }

    /**
     * Approved catalog entries this farm requested and can publish.
     *
     * @return list<array<string, mixed>>
     */
    private function ownerManagerGamefowlCatalog(Farm $farm): array
    {
        return GamefowlCatalog::query()
            ->where('status', GamefowlCatalog::STATUS_ACTIVE)
            ->requestedByFarm($farm->id)
            ->with(['bloodline', 'ageType'])
            ->latest()
            ->get()
            ->map(function (GamefowlCatalog $gamefowl) {
                $images = $gamefowl->images ?? [];
                $image = $images[$gamefowl->primary_image_index ?? 0] ?? ($images[0] ?? null);

                return [
                    'id' => $gamefowl->id,
                    'title' => $gamefowl->bloodline?->name ?: $gamefowl->name,
                    'composition' => $gamefowl->name,
                    'age' => $gamefowl->ageType?->name,
                    'sex' => $gamefowl->sex,
                    'image' => $image,
                ];
            })
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function ownerManagerGamefowlListings(Farm $farm): array
    {
        $listings = FarmGamefowlListing::query()
            ->where('farm_id', $farm->id)
            ->whereIn('status', ['active', 'inactive'])
            ->with(['gamefowl.bloodline', 'gamefowl.ageType'])
            ->latest()
            ->get();

        $bundleIds = $listings
            ->filter(fn (FarmGamefowlListing $listing) => $listing->is_bundle)
            ->flatMap(fn (FarmGamefowlListing $listing) => $listing->bundle_catalog_ids ?? [])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $bundleBirds = $bundleIds->isEmpty()
            ? collect()
            : GamefowlCatalog::query()
                ->with(['bloodline', 'ageType'])
                ->whereIn('id', $bundleIds->all())
                ->get()
                ->keyBy(fn (GamefowlCatalog $gamefowl) => (int) $gamefowl->id);

        return $listings
            ->map(function (FarmGamefowlListing $listing) use ($bundleBirds) {
                $gamefowl = $listing->gamefowl;
                $payload = [
                    'id' => $listing->id,
                    'catalog_id' => $listing->is_bundle ? null : $listing->gamefowl_catalog_id,
                    'is_bundle' => (bool) $listing->is_bundle,
                    'title' => $gamefowl?->bloodline?->name ?: $gamefowl?->name,
                    'composition' => $gamefowl?->name,
                    'age' => $gamefowl?->ageType?->name,
                    'sex' => $gamefowl?->sex,
                    'category' => $gamefowl?->bloodline?->name ?: 'Uncategorized',
                    'price' => $listing->price,
                    'selling_unit' => $listing->selling_unit,
                    'stocks' => $listing->stock,
                    'release_option' => $listing->release_option,
                    'release_date' => $listing->release_date?->format('Y-m-d'),
                    'popularity' => $listing->popularity,
                    'status' => $listing->status,
                    'image' => $listing->is_bundle && filled($listing->bundle_image)
                        ? $listing->bundle_image
                        : $this->gamefowlPrimaryImage($gamefowl),
                ];

                if (! $listing->is_bundle) {
                    return $payload;
                }

                $members = collect($listing->bundle_catalog_ids ?? [])
                    ->map(fn ($id) => $bundleBirds->get((int) $id))
                    ->filter();
                $names = $members
                    ->map(fn (GamefowlCatalog $bird) => $bird->bloodline?->name ?: $bird->name)
                    ->filter()
                    ->values();

                $payload['title'] = $listing->bundle_name ?: 'Gamefowl Bundle';
                $payload['composition'] = $names->isNotEmpty() ? $names->join(', ') : ($listing->bundle_type ?: 'Bundle');
                $payload['age'] = $listing->bundle_type;
                $payload['sex'] = 'Bundle';
                $payload['category'] = $listing->bundle_type ?: 'Bundle';

                return $payload;
            })
            ->all();
    }

    /**
     * @param  list<int>  $catalogIds
     * @return list<int>
     */
    private function catalogIdsRequestedByFarm(Farm $farm, array $catalogIds): array
    {
        $catalogIds = array_values(array_unique(array_map('intval', $catalogIds)));
        if ($catalogIds === []) {
            return [];
        }

        return GamefowlCatalog::query()
            ->where('status', GamefowlCatalog::STATUS_ACTIVE)
            ->requestedByFarm($farm->id)
            ->whereIn('id', $catalogIds)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function gamefowlPrimaryImage(?GamefowlCatalog $gamefowl): ?string
    {
        $images = $gamefowl?->images ?? [];

        return $images[$gamefowl?->primary_image_index ?? 0] ?? ($images[0] ?? null);
    }

    private function gamefowlListingCanBeSold(FarmGamefowlListing $listing): bool
    {
        $catalogIds = $listing->is_bundle
            ? array_map('intval', $listing->bundle_catalog_ids ?? [])
            : array_filter([(int) $listing->gamefowl_catalog_id]);

        $catalogIds = array_values(array_unique($catalogIds));
        if ($catalogIds === []) {
            return false;
        }

        return GamefowlCatalog::query()
            ->whereIn('id', $catalogIds)
            ->where('status', GamefowlCatalog::STATUS_ACTIVE)
            ->count() === count($catalogIds);
    }

    private function gamefowlMatchesSex(?GamefowlCatalog $gamefowl, string $sex): bool
    {
        $value = strtolower(trim((string) ($gamefowl?->sex ?? '')));

        return $sex === 'male'
            ? in_array($value, ['male', 'm'], true)
            : in_array($value, ['female', 'f'], true);
    }

    public function ownerManagerUpdateBranding(Request $request)
    {
        $agrivet = auth()->user()->managedAgrivet;
        abort_unless($agrivet, 404);

        $request->validate([
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:5120',
            'banner' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:10240',
        ]);

        if (! $request->hasFile('logo') && ! $request->hasFile('banner')) {
            return back()->withErrors([
                'logo' => 'Choose a logo or a banner to upload.',
            ]);
        }

        $oldValues = $agrivet->only(['logo_url', 'banner_url']);
        $updates = [];

        if ($request->hasFile('logo')) {
            $updates['logo_url'] = $request->file('logo')->store('agrivets/logos', 'public');
        }

        if ($request->hasFile('banner')) {
            $updates['banner_url'] = $request->file('banner')->store('agrivets/banners', 'public');
        }

        $agrivet->update($updates);

        ActivityLog::log(
            'updated',
            "Agrivet branding updated: {$agrivet->name}",
            $agrivet,
            $oldValues,
            $agrivet->fresh()->only(['logo_url', 'banner_url']),
        );

        $message = match (true) {
            isset($updates['logo_url'], $updates['banner_url']) => 'Logo and banner updated.',
            isset($updates['logo_url']) => 'Logo updated.',
            default => 'Banner updated.',
        };

        return back()->with('success', $message);
    }

    public function ownerManagerStores()
    {
        $user = auth()->user();
        $agrivet = $user->managedAgrivet;

        if (! $agrivet && $user->managedFarm) {
            return redirect()->route('dashboard.owner-manager.farm');
        }

        $zones = Zone::where('status', true)->orderBy('name')->get(['id', 'name', 'boundary']);

        return Inertia::render('Dashboard/OwnerManagerStores', [
            'agrivet' => $agrivet,
            'shops' => $agrivet ? $agrivet->shops : [],
            'zones' => $zones->map(fn ($z) => ['id' => $z->id, 'name' => $z->name, 'boundary' => $z->boundary]),
        ]);
    }

    public function ownerManagerStoreShop(Request $request)
    {
        $agrivet = auth()->user()->managedAgrivet;
        abort_unless($agrivet, 404);

        return app(AgrivetController::class)->storeShop($request, $agrivet->id);
    }

    public function ownerManagerStoreInformation($shopId)
    {
        $agrivet = auth()->user()->managedAgrivet;
        if (! $agrivet) {
            return redirect()->route('dashboard.owner-manager.stores');
        }

        return app(AgrivetController::class)->showStoreInformation($agrivet->id, $shopId);
    }

    public function ownerManagerStoreIncome(Request $request, $shopId)
    {
        $agrivet = auth()->user()->managedAgrivet;
        if (! $agrivet) {
            return redirect()->route('dashboard.owner-manager.stores');
        }

        $shop = $agrivet->shops()->where('id', $shopId)->firstOrFail();

        $month = (int) $request->input('month', now()->month);
        $year = (int) $request->input('year', now()->year);

        if ($month < 1 || $month > 12) {
            $month = (int) now()->month;
        }

        if ($year < 2000 || $year > 2100) {
            $year = (int) now()->year;
        }

        $accountNumber = $shop->account_number ?? '';
        $maskedAccount = $accountNumber !== ''
            ? substr($accountNumber, 0, max(0, strlen($accountNumber) - 4)).'****'
            : '—';

        $payoutMethod = $shop->bank_name ?: 'GCash';

        $incomeRows = DB::table('order_items')
            ->where('shop_id', $shop->id)
            ->where('item_status', $this->deliveredItemStatusId())
            ->whereYear('created_at', $year)
            ->whereMonth('created_at', $month)
            ->select(
                DB::raw('DATE(created_at) as income_date'),
                DB::raw('MAX(created_at) as transferred_at'),
                DB::raw('COALESCE(SUM(quantity * price_at_purchase - COALESCE(platform_fee, 0)), 0) as amount'),
                DB::raw('COUNT(*) as item_count'),
            )
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderByDesc('income_date')
            ->get();

        $incomes = $incomeRows->map(function ($row, $index) use ($payoutMethod, $maskedAccount) {
            return [
                'id' => $index + 1,
                'transferred_at' => $row->transferred_at,
                'amount' => (float) $row->amount,
                'method' => 'Transfer to '.$payoutMethod,
                'account_number' => $maskedAccount,
                'item_count' => (int) $row->item_count,
            ];
        })->values()->toArray();

        $fullAddress = collect([
            $shop->shop_address,
            $shop->shop_city,
            $shop->shop_province,
            $shop->shop_postal_code,
        ])->filter()->implode(', ');

        return Inertia::render('Dashboard/OwnerManagerStoreIncome', [
            'shop' => [
                'id' => $shop->id,
                'shop_name' => $shop->shop_name,
                'shop_address' => $fullAddress,
                'bank_name' => $shop->bank_name,
                'account_number' => $maskedAccount,
            ],
            'incomes' => $incomes,
            'filters' => [
                'month' => $month,
                'year' => $year,
            ],
        ]);
    }

    public function ownerManagerUpdateShop(Request $request, $shopId)
    {
        $agrivet = auth()->user()->managedAgrivet;
        abort_unless($agrivet, 404);

        return app(AgrivetController::class)->updateShop($request, $agrivet->id, $shopId);
    }

    public function ownerManagerRemoveShop($shopId)
    {
        $agrivet = auth()->user()->managedAgrivet;
        abort_unless($agrivet, 404);

        return app(AgrivetController::class)->removeShop($agrivet->id, $shopId);
    }

    public function ownerManagerReactivateShop($shopId)
    {
        $agrivet = auth()->user()->managedAgrivet;
        abort_unless($agrivet, 404);

        return app(AgrivetController::class)->reactivateShop($agrivet->id, $shopId);
    }

    public function ownerManagerUpdateShopCoverPhoto(Request $request, $shopId)
    {
        $agrivet = auth()->user()->managedAgrivet;
        abort_unless($agrivet, 404);

        return app(AgrivetController::class)->updateShopCoverPhoto($request, $agrivet->id, $shopId);
    }

    public function ownerManagerUpdateShopPermitPhoto(Request $request, $shopId)
    {
        $agrivet = auth()->user()->managedAgrivet;
        abort_unless($agrivet, 404);

        return app(AgrivetController::class)->updateShopPermitPhoto($request, $agrivet->id, $shopId);
    }

    public function ownerManagerReassignVendor(Request $request, $shopId, $vendorId)
    {
        $agrivet = auth()->user()->managedAgrivet;
        abort_unless($agrivet, 404);

        return app(AgrivetController::class)->reassignVendor($request, $agrivet->id, $shopId, $vendorId);
    }

    public function ownerManagerUpdateVendorStatus($shopId, $vendorId)
    {
        $agrivet = auth()->user()->managedAgrivet;
        abort_unless($agrivet, 404);

        return app(AgrivetController::class)->updateVendorStatus($agrivet->id, $shopId, $vendorId);
    }

    public function ownerManagerStoreVendor(Request $request, $shopId)
    {
        $agrivet = auth()->user()->managedAgrivet;
        abort_unless($agrivet, 404);

        return app(AgrivetController::class)->storeVendor($request, $agrivet->id, $shopId);
    }

    public function ownerManagerStoreShopListing(Request $request, $shopId)
    {
        $agrivet = auth()->user()->managedAgrivet;
        abort_unless($agrivet, 404);

        return app(AgrivetController::class)->storeShopListing($request, $agrivet->id, $shopId);
    }

    public function ownerManagerUpdateShopListing(Request $request, $shopId, $itemId)
    {
        $agrivet = auth()->user()->managedAgrivet;
        abort_unless($agrivet, 404);

        return app(AgrivetController::class)->updateShopListing($request, $agrivet->id, $shopId, $itemId);
    }

    public function ownerManagerStoreShopBundle(Request $request, $shopId)
    {
        $agrivet = auth()->user()->managedAgrivet;
        abort_unless($agrivet, 404);

        return app(AgrivetController::class)->storeShopBundle($request, $agrivet->id, $shopId);
    }

    public function ownerManagerProductsCreate($shopId)
    {
        $agrivet = auth()->user()->managedAgrivet;
        abort_unless($agrivet, 404);

        $shop = $agrivet->shops()->where('id', $shopId)->firstOrFail();

        return Inertia::render('Dashboard/Vendor/RegisterProduct', array_merge(
            $this->productCatalogFormProps(),
            [
                'shop' => [
                    'id' => $shop->id,
                    'shop_name' => $shop->shop_name,
                ],
                'authUser' => [
                    'name' => auth()->user()->name,
                    'role' => 'Owner / Manager',
                ],
                'layoutType' => 'owner_manager',
                'submitUrl' => "/dashboard/owner-manager/stores/{$shopId}/product-catalog",
                'backUrl' => "/dashboard/owner-manager/stores/{$shopId}/store-information?tab=products",
                'requiresApproval' => true,
            ]
        ));
    }

    public function ownerManagerProductCatalogStore(Request $request, $shopId)
    {
        $agrivet = auth()->user()->managedAgrivet;
        abort_unless($agrivet, 404);

        $agrivet->shops()->where('id', $shopId)->firstOrFail();

        $catalog = $this->createProductCatalogFromRequest($request, ProductCatalog::STATUS_PENDING);

        ActivityLog::log(
            'created',
            "Product registration request submitted: {$request->product_name}",
            $catalog,
            null,
            $catalog->toArray()
        );

        return redirect()
            ->to(route('dashboard.owner-manager.stores.store-information', $shopId).'?tab=products')
            ->with('success', 'Your product registration request has been submitted and is pending approval.');
    }

    /**
     * @return array<string, mixed>
     */
    private function productCatalogFormProps(): array
    {
        $categories = Category::where('status', 'active')
            ->orderBy('category_name')
            ->get()
            ->map(fn ($category) => [
                'id' => $category->id,
                'name' => $category->category_name,
            ]);

        $subCategories = SubCategory::where('sub_category_status', 'active')
            ->orderBy('sub_category_name')
            ->get()
            ->map(fn ($subCategory) => [
                'id' => $subCategory->id,
                'name' => $subCategory->sub_category_name,
            ]);

        return [
            'categories' => $categories,
            'subCategories' => $subCategories,
        ];
    }

    public function ownerManagerOrders()
    {
        $user = auth()->user();
        $agrivet = $user->managedAgrivet;
        $orders = [];

        $deliveryMethods = [];
        $preparingItemStatusId = $this->preparingItemStatusId();

        if ($agrivet) {
            $shopIds = $agrivet->shops()->pluck('id')->all();
            if (! empty($shopIds)) {
                $orders = $this->buildShopOrders($shopIds, $preparingItemStatusId);
            }
        }

        $farm = $user->managedFarm;
        if ($farm) {
            $orders = collect($orders)
                ->merge(app(FarmOrderService::class)->ownerManagerCards((int) $farm->id))
                ->sortByDesc(fn (array $order) => $order['dateOfOrder'] ?? '')
                ->values()
                ->all();
        }

        if ($agrivet || $farm) {
            $deliveryMethods = $this->activeDeliveryMethods();
        }

        return Inertia::render('Dashboard/OwnerManagerOrders', [
            'orderChannels' => array_values(array_filter([
                $agrivet ? 'agrivet-orders.'.$agrivet->id : null,
                $farm ? 'farm.'.$farm->id : null,
            ])),
            'agrivet' => $agrivet,
            'orders' => $orders,
            'deliveryMethods' => $deliveryMethods,
            'preparingItemStatusId' => $preparingItemStatusId ?: null,
        ]);
    }

    public function ownerManagerSupport()
    {
        return Inertia::render('Dashboard/OwnerManagerSupport', [
            'tickets' => SupportTicketController::ticketsForUser((int) auth()->id()),
            'submitTicketUrl' => route('dashboard.owner-manager.support.tickets.store'),
            'ticketActionsBaseUrl' => url('/dashboard/owner-manager/support/tickets'),
        ]);
    }

    public function superAdminSupport()
    {
        return Inertia::render('Dashboard/SuperAdminSupport', [
            'tickets' => SupportTicketController::ticketsForAdmin(),
        ]);
    }

    public function adminSupport()
    {
        return Inertia::render('Dashboard/AdminSupport', [
            'tickets' => SupportTicketController::ticketsForAdmin(),
        ]);
    }

    public function ownerManagerConfirmFarmOrder(int $orderId)
    {
        $user = auth()->user();
        $farm = $user->managedFarm;
        abort_unless($farm, 404);

        $farmOrder = FarmOrder::query()
            ->where('order_id', $orderId)
            ->where('farm_id', $farm->id)
            ->whereNotNull('deposit_paid_at')
            ->firstOrFail();

        try {
            app(FarmOrderService::class)->confirm($farmOrder, $user);
        } catch (HttpException $exception) {
            return redirect()
                ->route('dashboard.owner-manager.orders')
                ->with('error', $exception->getMessage() ?: 'This farm order cannot be confirmed.');
        }

        return redirect()
            ->route('dashboard.owner-manager.orders')
            ->with('success', 'Farm order confirmed.');
    }

    public function ownerManagerDonePreparingFarmOrder(int $orderId)
    {
        $user = auth()->user();
        $farm = $user->managedFarm;
        abort_unless($farm, 404);

        $farmOrder = FarmOrder::query()
            ->where('order_id', $orderId)
            ->where('farm_id', $farm->id)
            ->whereNotNull('deposit_paid_at')
            ->firstOrFail();

        try {
            app(FarmOrderService::class)->markPrepared($farmOrder, $user);
        } catch (HttpException $exception) {
            return redirect()
                ->route('dashboard.owner-manager.orders')
                ->with('error', $exception->getMessage() ?: 'This farm order cannot be marked as done preparing.');
        }

        return redirect()
            ->route('dashboard.owner-manager.orders')
            ->with('success', 'Order marked as done preparing.');
    }

    public function ownerManagerReadyForPickupFarmOrder(int $orderId)
    {
        $user = auth()->user();
        $farm = $user->managedFarm;
        abort_unless($farm, 404);

        $farmOrder = FarmOrder::query()
            ->where('order_id', $orderId)
            ->where('farm_id', $farm->id)
            ->whereNotNull('deposit_paid_at')
            ->firstOrFail();

        try {
            app(FarmOrderService::class)->markReadyForPickup($farmOrder, $user);
        } catch (HttpException $exception) {
            return redirect()
                ->route('dashboard.owner-manager.orders')
                ->with('error', $exception->getMessage() ?: 'This farm order cannot be marked ready for pickup.');
        }

        return redirect()
            ->route('dashboard.owner-manager.orders')
            ->with('success', 'Order moved to For Pick-up.');
    }

    public function ownerManagerAcceptOrder(int $orderId)
    {
        $shopIds = $this->ownerManagerShopIdsOrAbort();
        $this->assertShopOrderAccess($orderId, $shopIds);

        $pendingStatusId = (int) DB::table('order_status')->where('stat_description', 'Pending')->value('id');
        $preparingStatusId = (int) DB::table('order_status')->where('stat_description', 'Preparing')->value('id');

        if (! $pendingStatusId || ! $preparingStatusId) {
            return redirect()->route('dashboard.owner-manager.orders')
                ->with('error', 'Order status configuration is missing.');
        }

        $orderShops = DB::table('order_shops')
            ->where('order_id', $orderId)
            ->whereIn('shop_id', $shopIds)
            ->get();

        if ($orderShops->isEmpty()) {
            abort(404);
        }

        if ($orderShops->contains(fn ($row) => (int) $row->order_status !== $pendingStatusId)) {
            return redirect()->route('dashboard.owner-manager.orders')
                ->with('error', 'Only pending orders can be accepted.');
        }

        $now = now();

        $error = $this->transitionShopOrderRows(
            $orderShops,
            $preparingStatusId,
            'Order accepted by owner/manager.',
            'owner_manager_dashboard',
        );
        if ($error) {
            return redirect()->route('dashboard.owner-manager.orders')->with('error', $error);
        }

        $preparingItemStatusId = DB::table('order_item_status')->where('stat_description', 'Preparing')->value('id');
        if ($preparingItemStatusId) {
            DB::table('order_items')
                ->where('order_id', $orderId)
                ->whereIn('shop_id', $shopIds)
                ->update(['item_status' => (int) $preparingItemStatusId, 'updated_at' => $now]);
            app(\App\Services\OrderRealtimeService::class)->shopOrder($orderId);
        }

        return redirect()->route('dashboard.owner-manager.orders')
            ->with('success', 'Order accepted successfully.');
    }

    public function ownerManagerDeclineOrder(Request $request, int $orderId)
    {
        $shopIds = $this->ownerManagerShopIdsOrAbort();
        $this->assertShopOrderAccess($orderId, $shopIds);

        $request->validate([
            'decline_reason' => 'required|string|max:1000',
        ]);

        $pendingStatusId = (int) DB::table('order_status')->where('stat_description', 'Pending')->value('id');
        $cancelledStatusId = (int) DB::table('order_status')->where('stat_description', 'Cancelled')->value('id');

        if (! $pendingStatusId || ! $cancelledStatusId) {
            return redirect()->route('dashboard.owner-manager.orders')
                ->with('error', 'Order status configuration is missing.');
        }

        $orderShops = DB::table('order_shops')
            ->where('order_id', $orderId)
            ->whereIn('shop_id', $shopIds)
            ->get();

        if ($orderShops->isEmpty()) {
            abort(404);
        }

        if ($orderShops->contains(fn ($row) => (int) $row->order_status !== $pendingStatusId)) {
            return redirect()->route('dashboard.owner-manager.orders')
                ->with('error', 'Only pending orders can be declined.');
        }

        $now = now();
        $declineReason = trim($request->input('decline_reason'));

        $error = $this->transitionShopOrderRows(
            $orderShops,
            $cancelledStatusId,
            $declineReason,
            'owner_manager_dashboard',
        );
        if ($error) {
            return redirect()->route('dashboard.owner-manager.orders')->with('error', $error);
        }

        $cancelledItemStatusId = DB::table('order_item_status')->where('stat_description', 'Cancelled')->value('id');
        if ($cancelledItemStatusId) {
            DB::table('order_items')
                ->where('order_id', $orderId)
                ->whereIn('shop_id', $shopIds)
                ->update(['item_status' => (int) $cancelledItemStatusId, 'updated_at' => $now]);
            app(\App\Services\OrderRealtimeService::class)->shopOrder($orderId);
        }

        return redirect()->route('dashboard.owner-manager.orders')
            ->with('success', 'Order declined successfully.');
    }

    public function ownerManagerMarkOrderReady(int $orderId)
    {
        $shopIds = $this->ownerManagerShopIdsOrAbort();
        $this->assertShopOrderAccess($orderId, $shopIds);

        $preparingStatusId = (int) DB::table('order_status')->where('stat_description', 'Preparing')->value('id');
        $readyStatus = $this->resolveShopReadyStatus($orderId);

        if (! $preparingStatusId || ! $readyStatus) {
            return redirect()->route('dashboard.owner-manager.orders')
                ->with('error', 'Unable to mark this order as ready. Check delivery method configuration.');
        }

        $orderShops = DB::table('order_shops')
            ->where('order_id', $orderId)
            ->whereIn('shop_id', $shopIds)
            ->get();

        if ($orderShops->isEmpty()) {
            abort(404);
        }

        if ($orderShops->contains(fn ($row) => (int) $row->order_status !== $preparingStatusId)) {
            return redirect()->route('dashboard.owner-manager.orders')
                ->with('error', 'Only orders being prepared can be marked as ready.');
        }

        $preparingItemStatusId = (int) DB::table('order_item_status')->where('stat_description', 'Preparing')->value('id');
        $remainingPreparingItems = DB::table('order_items')
            ->where('order_id', $orderId)
            ->whereIn('shop_id', $shopIds)
            ->where('item_status', $preparingItemStatusId)
            ->count();

        if ($remainingPreparingItems > 0) {
            return redirect()->route('dashboard.owner-manager.orders')
                ->with('error', 'Mark every item as done preparing before marking the order ready.');
        }

        $error = $this->transitionShopOrderRows(
            $orderShops,
            $readyStatus['order_status_id'],
            'Order marked as ready by owner/manager.',
            'owner_manager_dashboard',
        );
        if ($error) {
            return redirect()->route('dashboard.owner-manager.orders')->with('error', $error);
        }

        return redirect()->route('dashboard.owner-manager.orders')
            ->with('success', 'Order marked as '.$readyStatus['label'].'.');
    }

    public function ownerManagerDonePreparingItem(int $orderId, int $orderItemId)
    {
        $shopIds = $this->ownerManagerShopIdsOrAbort();
        $this->assertShopOrderAccess($orderId, $shopIds);

        $preparingItemStatusId = (int) DB::table('order_item_status')->where('stat_description', 'Preparing')->value('id');
        $readyStatus = $this->resolveShopReadyStatus($orderId);

        if (! $preparingItemStatusId || ! $readyStatus || ! $readyStatus['order_item_status_id']) {
            return redirect()->route('dashboard.owner-manager.orders')
                ->with('error', 'Unable to update item status. Check delivery method configuration.');
        }

        $orderItem = DB::table('order_items')
            ->where('id', $orderItemId)
            ->where('order_id', $orderId)
            ->whereIn('shop_id', $shopIds)
            ->first();

        if (! $orderItem) {
            abort(404);
        }

        if ((int) $orderItem->item_status !== $preparingItemStatusId) {
            return redirect()->route('dashboard.owner-manager.orders')
                ->with('error', 'Only items currently being prepared can be marked as done.');
        }

        DB::table('order_items')
            ->where('id', $orderItemId)
            ->update([
                'item_status' => $readyStatus['order_item_status_id'],
                'updated_at' => now(),
            ]);
        app(\App\Services\OrderRealtimeService::class)->shopOrder($orderId);

        return redirect()->route('dashboard.owner-manager.orders')
            ->with('success', 'Item marked as done preparing.');
    }

    public function ownerManagerDoneStorePickup(int $orderId)
    {
        $shopIds = $this->ownerManagerShopIdsOrAbort();
        $this->assertShopOrderAccess($orderId, $shopIds);

        $error = $this->completePickupFromStore(
            $orderId,
            $shopIds,
            'Customer picked up the order from the store.',
            'owner_manager_dashboard',
        );

        if ($error) {
            return redirect()->route('dashboard.owner-manager.orders')
                ->with('error', $error);
        }

        return redirect()->route('dashboard.owner-manager.orders')
            ->with('success', 'Order marked as picked up from the store.');
    }

    public function admin()
    {
        return Inertia::render('Dashboard/AdminDashboard', [
            'insights' => $this->platformInsights(includeSuperAdmins: false),
        ]);
    }

    private function ownerManagerShopIdsOrAbort(): array
    {
        $agrivet = auth()->user()->managedAgrivet;
        abort_unless($agrivet, 404);

        return $agrivet->shops()->pluck('id')->all();
    }

    /**
     * @return array{id: int, name: string}|null
     */
    private function ownerManagerFarmPayload($user): ?array
    {
        $farm = $user->managedFarm;

        if (! $farm) {
            return null;
        }

        return [
            'id' => $farm->id,
            'name' => $farm->name,
        ];
    }

    private function ownerManagerPeriod(Request $request): string
    {
        $period = $request->string('period')->toString();

        return in_array($period, ['day', 'week', 'month', 'year'], true) ? $period : 'month';
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function ownerManagerPeriodRange(string $period): array
    {
        $now = now();

        return match ($period) {
            'day' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'week' => [$now->copy()->startOfWeek(), $now->copy()->endOfWeek()],
            'year' => [$now->copy()->startOfYear(), $now->copy()->endOfYear()],
            default => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
        };
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function ownerManagerPreviousPeriodRange(string $period): array
    {
        $now = now();

        return match ($period) {
            'day' => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay()],
            'week' => [$now->copy()->subWeek()->startOfWeek(), $now->copy()->subWeek()->endOfWeek()],
            'year' => [$now->copy()->subYear()->startOfYear(), $now->copy()->subYear()->endOfYear()],
            default => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
        };
    }

    private function ownerManagerComparisonLabel(string $period): string
    {
        return match ($period) {
            'day' => 'from yesterday',
            'week' => 'from last week',
            'year' => 'from last year',
            default => 'from last month',
        };
    }

    /**
     * @return array{
     *     total_orders: int,
     *     items_sold: int,
     *     total_revenue: float,
     *     average_rating: int|float,
     *     store_stats: array<int, mixed>,
     *     top_products: array<int, mixed>,
     *     new_customers: int,
     *     returning_customers: int,
     *     total_customers: int,
     *     top_buyers: array<int, mixed>,
     *     revenue_by_category: array<int, mixed>,
     *     comparison_label: string,
     *     trends: array{total_orders: null, items_sold: null, total_revenue: null}
     * }
     */
    private function emptyOwnerManagerStats(string $period): array
    {
        return [
            'total_orders' => 0,
            'items_sold' => 0,
            'total_revenue' => 0,
            'average_rating' => 0,
            'store_stats' => [],
            'top_products' => [],
            'new_customers' => 0,
            'returning_customers' => 0,
            'total_customers' => 0,
            'top_buyers' => [],
            'revenue_by_category' => [],
            'comparison_label' => $this->ownerManagerComparisonLabel($period),
            'trends' => [
                'total_orders' => null,
                'items_sold' => null,
                'total_revenue' => null,
            ],
        ];
    }

    /**
     * Paid sales, including lines already marked delivered, excluding cancellations.
     *
     * @param  array<int>  $shopIds
     */
    private function ownerManagerSalesItemsQuery(array $shopIds, Carbon $start, Carbon $end)
    {
        $cancelledItemStatusId = (int) (DB::table('order_item_status')->where('stat_description', 'Cancelled')->value('id') ?? 0);
        $deliveredItemStatusId = $this->deliveredItemStatusId();
        $deliveredOrderStatusId = (int) (DB::table('order_status')->where('stat_description', 'Delivered')->value('id') ?? 0);

        $query = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->leftJoin('order_details', 'orders.order_detail_id', '=', 'order_details.id')
            ->whereIn('order_items.shop_id', $shopIds)
            ->whereBetween(
                DB::raw('COALESCE(orders.ordered_at, order_items.created_at)'),
                [$start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')],
            );

        if ($cancelledItemStatusId > 0) {
            $query->where(function ($status) use ($cancelledItemStatusId) {
                $status->whereNull('order_items.item_status')
                    ->orWhere('order_items.item_status', '!=', $cancelledItemStatusId);
            });
        }

        $query->where(function ($q) use ($deliveredItemStatusId, $deliveredOrderStatusId) {
            $q->where('order_details.payment_status', 'paid');

            if ($deliveredItemStatusId > 0) {
                $q->orWhere('order_items.item_status', $deliveredItemStatusId);
            }

            if ($deliveredOrderStatusId > 0) {
                $q->orWhereExists(function ($sub) use ($deliveredOrderStatusId) {
                    $sub->selectRaw('1')
                        ->from('order_shops')
                        ->whereColumn('order_shops.order_id', 'order_items.order_id')
                        ->whereColumn('order_shops.shop_id', 'order_items.shop_id')
                        ->where('order_shops.order_status', $deliveredOrderStatusId);
                });
            }
        });

        return $query;
    }

    /**
     * @param  array<int>  $shopIds
     * @return array{orders: int, items_sold: int, revenue: float}
     */
    private function ownerManagerKeyMetrics(array $shopIds, int $deliveredItemStatusId, Carbon $start, Carbon $end): array
    {
        $orders = (int) DB::table('order_items')
            ->whereIn('shop_id', $shopIds)
            ->whereBetween('created_at', [$start, $end])
            ->distinct('order_id')
            ->count('order_id');

        $itemsSold = (int) DB::table('order_items')
            ->whereIn('shop_id', $shopIds)
            ->where('item_status', $deliveredItemStatusId)
            ->whereBetween('created_at', [$start, $end])
            ->sum('quantity');

        $revenueRow = $this->ownerManagerSalesItemsQuery($shopIds, $start, $end)
            ->selectRaw('COALESCE(SUM(order_items.quantity * order_items.price_at_purchase - COALESCE(order_items.platform_fee, 0)), 0) as total')
            ->first();
        $revenue = (float) ($revenueRow->total ?? 0);

        return [
            'orders' => $orders,
            'items_sold' => $itemsSold,
            'revenue' => $revenue,
        ];
    }

    /**
     * @param  array<int>  $shopIds
     * @return array{orders: \Illuminate\Support\Collection<int|string, mixed>, revenue: \Illuminate\Support\Collection<int|string, mixed>}
     */
    private function ownerManagerShopMetricMap(array $shopIds, Carbon $start, Carbon $end): array
    {
        $orders = DB::table('order_items')
            ->whereIn('shop_id', $shopIds)
            ->whereBetween('created_at', [$start, $end])
            ->select('shop_id', DB::raw('COUNT(DISTINCT order_id) as orders'))
            ->groupBy('shop_id')
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->shop_id => (int) $row->orders]);

        $revenue = $this->ownerManagerSalesItemsQuery($shopIds, $start, $end)
            ->select(
                'order_items.shop_id',
                DB::raw('COALESCE(SUM(order_items.quantity * order_items.price_at_purchase - COALESCE(order_items.platform_fee, 0)), 0) as revenue'),
            )
            ->groupBy('order_items.shop_id')
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->shop_id => (float) $row->revenue]);

        return [
            'orders' => $orders,
            'revenue' => $revenue,
        ];
    }

    /**
     * Shared Super Admin and Admin dashboard figures.
     *
     * Orders and item totals count paid lines that were not cancelled.
     * Store revenue is the merchandise total for those lines.
     *
     * @return array<string, mixed>
     */
    private function platformInsights(bool $includeSuperAdmins): array
    {
        $userTypes = ['admin', 'vendor', 'veterinarian', 'rider', 'shipping_partner'];
        if ($includeSuperAdmins) {
            $userTypes[] = 'super_admin';
        }

        $userRows = DB::table('users')
            ->select('user_type', 'status', DB::raw('count(*) as count'))
            ->whereIn('user_type', $userTypes)
            ->groupBy('user_type', 'status')
            ->get()
            ->groupBy('user_type');

        $roleStat = function (string $type) use ($userRows): array {
            $rows = $userRows->get($type, collect());
            $total = (int) $rows->sum('count');
            $active = (int) $rows
                ->filter(fn ($row) => strtolower((string) $row->status) === 'active')
                ->sum('count');

            return [
                'total' => $total,
                'active' => $active,
                'inactive' => max(0, $total - $active),
            ];
        };

        $agrivetRows = DB::table('agrivets')
            ->select('status', DB::raw('count(*) as count'))
            ->groupBy('status')
            ->get();
        $agrivetTotal = (int) $agrivetRows->sum('count');
        $agrivetActive = (int) $agrivetRows
            ->filter(fn ($row) => strtolower((string) $row->status) === 'active')
            ->sum('count');

        $monthStart = now()->copy()->startOfMonth();
        $monthEnd = now()->copy()->endOfMonth();
        $previousMonthStart = now()->copy()->subMonthNoOverflow()->startOfMonth();
        $previousMonthEnd = now()->copy()->subMonthNoOverflow()->endOfMonth();

        $storesTotal = (int) DB::table('shops')->count();
        $storesActive = (int) DB::table('shops')
            ->whereRaw('lower(shop_status) = ?', ['active'])
            ->where(function ($query) {
                $query->whereNull('agrivet_id')
                    ->orWhereExists(function ($agrivet) {
                        $agrivet->select(DB::raw(1))
                            ->from('agrivets')
                            ->whereColumn('agrivets.id', 'shops.agrivet_id')
                            ->whereRaw('LOWER(TRIM(agrivets.status)) = ?', ['active']);
                    });
            })
            ->count();
        $storesBeforeThisMonth = (int) DB::table('shops')
            ->where(function ($query) use ($monthStart) {
                $query->where('created_at', '<', $monthStart)
                    ->orWhereNull('created_at');
            })
            ->count();

        $ordersTotal = $this->platformOrderCount();
        $ordersMonth = $this->platformOrderCount($monthStart, $monthEnd);
        $ordersPreviousMonth = $this->platformOrderCount($previousMonthStart, $previousMonthEnd);

        $itemsSold = $this->platformItemsSold();
        $itemsMonth = $this->platformItemsSold($monthStart, $monthEnd);
        $itemsPreviousMonth = $this->platformItemsSold($previousMonthStart, $previousMonthEnd);

        $avgItemsPerOrder = $ordersTotal > 0 ? round($itemsSold / $ordersTotal, 1) : 0;

        $userStats = [
            'admins' => $roleStat('admin'),
            'agrivets' => [
                'total' => $agrivetTotal,
                'active' => $agrivetActive,
                'inactive' => max(0, $agrivetTotal - $agrivetActive),
            ],
            'vendors' => $roleStat('vendor'),
            'veterinarians' => $roleStat('veterinarian'),
            'riders' => $roleStat('rider'),
            'shippingPartners' => $roleStat('shipping_partner'),
        ];

        if ($includeSuperAdmins) {
            $userStats = ['superAdmins' => $roleStat('super_admin')] + $userStats;
        }

        return [
            'userStats' => $userStats,
            'orderMetrics' => [
                'storesTotal' => $storesTotal,
                'storesActive' => $storesActive,
                'storesTrend' => $this->formatTrend($this->percentageChange($storesTotal, $storesBeforeThisMonth)),
                'ordersTotal' => number_format($ordersTotal),
                'ordersMonth' => number_format($ordersMonth),
                'ordersTrend' => $this->formatTrend($this->percentageChange($ordersMonth, $ordersPreviousMonth)),
                'itemsSold' => number_format($itemsSold),
                'itemsTrend' => $this->formatTrend($this->percentageChange($itemsMonth, $itemsPreviousMonth)),
                'avgItemsPerOrder' => number_format($avgItemsPerOrder, 1),
            ],
            'topStores' => $this->platformTopStores(),
            'topRiders' => $this->platformTopRiders(),
            'notificationCount' => 0,
        ];
    }

    /**
     * Paid order lines that still count as a sale.
     */
    private function platformSalesItemsQuery()
    {
        $cancelledItemStatusId = $this->lookupStatusId('order_item_status', 'Cancelled');

        $query = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->join('order_details', 'orders.order_detail_id', '=', 'order_details.id')
            ->where('order_details.payment_status', 'paid');

        if ($cancelledItemStatusId > 0) {
            $query->where(function ($status) use ($cancelledItemStatusId) {
                $status->whereNull('order_items.item_status')
                    ->orWhere('order_items.item_status', '!=', $cancelledItemStatusId);
            });
        }

        return $query;
    }

    private function platformOrderCount(?Carbon $start = null, ?Carbon $end = null): int
    {
        $query = $this->platformSalesItemsQuery();
        $this->constrainOrderedAt($query, $start, $end);

        return (int) $query->distinct()->count('order_items.order_id');
    }

    private function platformItemsSold(?Carbon $start = null, ?Carbon $end = null): int
    {
        $query = $this->platformSalesItemsQuery();
        $this->constrainOrderedAt($query, $start, $end);

        return (int) $query->sum('order_items.quantity');
    }

    private function constrainOrderedAt($query, ?Carbon $start, ?Carbon $end): void
    {
        if ($start === null || $end === null) {
            return;
        }

        $query->whereBetween('orders.ordered_at', [$start, $end]);
    }

    /**
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function platformTopStores()
    {
        $orderStats = $this->platformSalesItemsQuery()
            ->select(
                'order_items.shop_id',
                DB::raw('COUNT(DISTINCT order_items.order_id) as orders'),
                DB::raw('COALESCE(SUM(order_items.quantity * order_items.price_at_purchase), 0) as revenue'),
            )
            ->groupBy('order_items.shop_id');

        $productStats = DB::table('items')
            ->select('shop_id', DB::raw('COUNT(*) as products'))
            ->groupBy('shop_id');

        return DB::table('shops')
            ->join('agrivets', 'shops.agrivet_id', '=', 'agrivets.id')
            ->leftJoinSub($orderStats, 'order_stats', 'order_stats.shop_id', '=', 'shops.id')
            ->leftJoinSub($productStats, 'product_stats', 'product_stats.shop_id', '=', 'shops.id')
            ->select(
                'shops.id',
                'shops.shop_name as name',
                'agrivets.name as agrivetName',
                DB::raw('COALESCE(order_stats.orders, 0) as orders'),
                DB::raw('COALESCE(product_stats.products, 0) as products'),
                DB::raw('COALESCE(order_stats.revenue, 0) as revenue'),
            )
            ->orderByDesc('orders')
            ->orderByDesc('revenue')
            ->limit(5)
            ->get()
            ->filter(fn ($shop) => (int) $shop->orders > 0)
            ->map(fn ($shop) => [
                'id' => $shop->id,
                'name' => $shop->name,
                'agrivetName' => $shop->agrivetName,
                'orders' => (int) $shop->orders,
                'products' => (int) $shop->products,
                'revenue' => '₱'.number_format((float) $shop->revenue, 2),
            ])
            ->values();
    }

    /**
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function platformTopRiders()
    {
        $deliveredStatusId = $this->lookupStatusId('order_status', 'Delivered');
        $cancelledStatusId = $this->lookupStatusId('order_status', 'Cancelled');

        if ($deliveredStatusId <= 0) {
            return collect();
        }

        $rows = DB::table('users')
            ->join('user_details', 'users.user_detail_id', '=', 'user_details.id')
            ->leftJoin('order_shops', 'order_shops.rider_id', '=', 'users.id')
            ->where('users.user_type', 'rider')
            ->select(
                'users.id',
                DB::raw("trim(concat(coalesce(user_details.first_name, ''), ' ', coalesce(user_details.last_name, ''))) as name"),
                DB::raw('sum(case when order_shops.order_status = '.$deliveredStatusId.' then 1 else 0 end) as deliveries'),
                DB::raw('sum(case when order_shops.order_status = '.$cancelledStatusId.' then 1 else 0 end) as cancelled'),
            )
            ->groupBy('users.id', 'user_details.first_name', 'user_details.last_name')
            ->get();

        $failedByRider = collect();
        if (Schema::hasTable('proof_of_delivery') && Schema::hasColumn('proof_of_delivery', 'rider_id')) {
            $failedByRider = DB::table('proof_of_delivery')
                ->where('status', 'failed')
                ->whereNotNull('rider_id')
                ->select('rider_id', DB::raw('count(*) as failed'))
                ->groupBy('rider_id')
                ->pluck('failed', 'rider_id');
        }

        return $rows
            ->map(function ($rider) use ($failedByRider) {
                $deliveries = (int) $rider->deliveries;
                $cancelled = (int) $rider->cancelled;
                $failed = (int) ($failedByRider[$rider->id] ?? 0);
                $attempts = $deliveries + $cancelled + $failed;

                return [
                    'id' => $rider->id,
                    'name' => $rider->name !== '' ? $rider->name : 'Rider',
                    'deliveries' => $deliveries,
                    'rating' => null,
                    'successRate' => $attempts > 0 ? (int) round(($deliveries / $attempts) * 100) : 0,
                ];
            })
            ->filter(fn ($rider) => $rider['deliveries'] > 0)
            ->sortByDesc('deliveries')
            ->take(5)
            ->values();
    }

    private function lookupStatusId(string $table, string $description): int
    {
        if (! Schema::hasTable($table)) {
            return 0;
        }

        return (int) (DB::table($table)->where('stat_description', $description)->value('id') ?? 0);
    }

    private function formatTrend(?float $change): ?string
    {
        if ($change === null) {
            return null;
        }

        $prefix = $change > 0 ? '+' : '';

        return $prefix.$change.'%';
    }

    private function percentageChange(float|int $current, float|int $previous): ?float
    {
        if ((float) $previous === 0.0) {
            return null;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }
}
