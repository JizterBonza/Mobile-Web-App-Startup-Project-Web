<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\EnsuresApiOwnership;
use App\Jobs\SendPendingPaymentReminder;
use App\Models\Address;
use App\Models\Cart;
use App\Models\Item;
use App\Models\MobileCheckoutSetting;
use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderItem;
use App\Models\OrderLog;
use App\Models\OrderShop;
use App\Models\OrderStatus;
use App\Models\Payment;
use App\Models\Shop;
use App\Models\User;
use App\Services\DeliveryFeeService;
use App\Services\OrderStatusTransitionService;
use App\Services\PaymongoService;
use App\Services\VoucherService;
use App\Support\PaymentMethodType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    use EnsuresApiOwnership;

    protected $paymongo;

    protected DeliveryFeeService $deliveryFeeService;

    protected VoucherService $voucherService;

    protected OrderStatusTransitionService $statusTransitions;

    public function __construct(
        PaymongoService $paymongo,
        DeliveryFeeService $deliveryFeeService,
        VoucherService $voucherService,
        OrderStatusTransitionService $statusTransitions,
    ) {
        $this->paymongo = $paymongo;
        $this->deliveryFeeService = $deliveryFeeService;
        $this->voucherService = $voucherService;
        $this->statusTransitions = $statusTransitions;
    }

    /**
     * Fetch all orders
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        if ($response = $this->rejectUserIdMismatch($request, $request->input('user_id'))) {
            return $response;
        }

        $query = Order::with(['user', 'orderDetail', 'orderItems', 'orderShops']);

        // Customers only see their own orders; staff may list all or filter by user_id.
        if (! $this->isStaff($request->user())) {
            $query->where('user_id', $this->authUserId($request));
        } elseif ($request->has('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->has('order_status')) {
            $query->whereHas('orderShops', function ($q) use ($request) {
                $q->where('order_status', $request->order_status);
            });
        }

        $query->orderBy('ordered_at', 'desc');

        $orders = $query->get();

        return response()->json([
            'success' => true,
            'data' => $orders,
            'count' => $orders->count(),
        ]);
    }

    /**
     * Fetch a single order by ID
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show(Request $request, $id)
    {
        $order = Order::with(['user', 'orderDetail', 'orderItems', 'orderShops'])->find($id);

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found',
            ], 404);
        }

        if ($response = $this->forbidUnlessOrderAccess($request, $order)) {
            return $response;
        }

        return response()->json([
            'success' => true,
            'data' => $order,
        ]);
    }

    /**
     * Fetch all orders by user ID
     *
     * @param  int  $userId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getByUser($userId, Request $request)
    {
        if ($response = $this->ensureSelfOrStaff($request, $userId)) {
            return $response;
        }

        $query = Order::with([
            'user',
            'orderDetail',
            'orderItems.item',
            'orderShops.shop.zone:id,name',
            'payment:payments.id,payments.order_id,payments.status,payments.payment_method',
        ])
            ->where('user_id', $userId);

        // Filter by order_status if provided (via order_shops)
        if ($request->has('order_status')) {
            $query->whereHas('orderShops', function ($q) use ($request) {
                $q->where('order_status', $request->order_status);
            });
        }

        // Order by ordered_at descending (newest first)
        $query->orderBy('ordered_at', 'desc');

        $orders = $query->get();

        $data = $orders->toArray();
        foreach ($data as &$order) {
            foreach ($order['order_items'] ?? [] as &$orderItem) {
                if (! isset($orderItem['item'])) {
                    continue;
                }
                $orderItem['item']['item_images'] = $this->firstItemImageUrl(
                    $orderItem['item']['item_images'] ?? null
                );
            }
        }
        unset($order, $orderItem);

        return response()->json([
            'success' => true,
            'data' => $data,
            'count' => count($data),
        ]);
    }

    /**
     * Fetch order-shops by rider ID with items per order_id and shop_id from order_items.
     *
     * Sample response:
     * {
     *   "success": true,
     *   "data": [
     *     {
     *       "order_shop_id": 1,
     *       "order_id": 5,
     *       "shop_id": 2,
     *       "rider_id": 10,
     *       "order_status": 1,
     *       "order": { "id": 5, "user_id": 3, "order_detail_id": 4, "order_status": 2, "rider_id": 10, "user": {...}, "orderDetail": {"address": {...}} },
     *       "shop": { "id": 2, "shop_name": "Agrivet A", "shop_address": "...", ... },
     *       "items": [
     *         { "id": 101, "order_id": 5, "item_id": 20, "shop_id": 2, "quantity": 2, "price_at_purchase": "150.00", "item": { "id": 20, "item_name": "Product X", ... } },
     *         { "id": 102, "order_id": 5, "item_id": 21, "shop_id": 2, "quantity": 1, "price_at_purchase": "80.00", "item": { "id": 21, "item_name": "Product Y", ... } }
     *       ]
     *     },
     *     { "order_shop_id": 2, "order_id": 5, "shop_id": 3, "rider_id": 10, "order_status": 1, "order": {...}, "shop": {...}, "items": [...] }
     *   ],
     *   "count": 2
     * }
     *
     * @param  int  $riderId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getByRider($riderId, Request $request)
    {
        if ($response = $this->ensureSelfOrStaffOrSameRider($request, $riderId)) {
            return $response;
        }

        $orderShopsQuery = OrderShop::where('rider_id', $riderId);

        if ($request->has('order_status')) {
            $orderShopsQuery->where('order_status', $request->order_status);
        }

        return $this->orderShopCollectionResponse($orderShopsQuery);
    }

    /**
     * Fetch every unassigned shop-order leg currently marked Ready for Delivery.
     */
    public function getReadyForDelivery(Request $request)
    {
        if ($response = $this->ensureRiderOrStaff($request)) {
            return $response;
        }

        $readyStatusId = OrderStatus::query()
            ->where('stat_description', OrderStatus::READY_FOR_DELIVERY)
            ->where('is_active', true)
            ->value('id');

        if (! $readyStatusId) {
            return response()->json([
                'success' => true,
                'data' => [],
                'count' => 0,
            ]);
        }

        $query = OrderShop::query()
            ->where('order_status', $readyStatusId)
            ->whereNull('rider_id');

        if ($request->user()->user_type === User::TYPE_RIDER) {
            $zoneIds = $request->user()->riderZones()->pluck('zones.id');
            if ($zoneIds->isNotEmpty()) {
                $query->whereHas('shop', fn ($shop) => $shop->whereIn('zone_id', $zoneIds));
            }
        }

        return $this->readyOrderCardResponse($query);
    }

    /**
     * Fetch mobile delivery cards assigned to the authenticated rider.
     */
    public function getActiveDeliveries(Request $request)
    {
        $rider = $request->user();
        if ($rider->user_type !== User::TYPE_RIDER) {
            return response()->json([
                'success' => false,
                'message' => 'Only riders may access active deliveries.',
            ], 403);
        }

        $activeStatusIds = $this->activeDeliveryStatusIds();

        if ($activeStatusIds->isEmpty()) {
            return response()->json([
                'success' => true,
                'data' => [],
                'count' => 0,
            ]);
        }

        $orderShops = OrderShop::query()
            ->with('status')
            ->where('rider_id', $rider->id)
            ->whereIn('order_status', $activeStatusIds)
            ->orderByDesc('created_at')
            ->get();

        if ($orderShops->isEmpty()) {
            return response()->json([
                'success' => true,
                'data' => [],
                'count' => 0,
            ]);
        }

        $data = $this->activeDeliveryCards($orderShops, false, true);

        return response()->json([
            'success' => true,
            'data' => $data,
            'count' => count($data),
        ]);
    }

    /**
     * Fetch one active delivery assigned to the authenticated rider.
     */
    public function getActiveDelivery(Request $request, $order_id)
    {
        $rider = $request->user();
        if ($rider->user_type !== User::TYPE_RIDER) {
            return response()->json([
                'success' => false,
                'message' => 'Only riders may access active deliveries.',
            ], 403);
        }

        $activeStatusIds = $this->activeDeliveryStatusIds();

        $orderShops = OrderShop::query()
            ->with('status')
            ->where('order_id', $order_id)
            ->where('rider_id', $rider->id)
            ->whereIn('order_status', $activeStatusIds)
            ->orderByDesc('created_at')
            ->get();

        if ($orderShops->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Active delivery not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $this->activeDeliveryCards($orderShops, true, true)[0],
        ]);
    }

    /**
     * Fetch completed delivery cards for the authenticated rider's history screen.
     */
    public function getRiderDeliveryHistory(Request $request)
    {
        $rider = $request->user();
        if ($rider->user_type !== User::TYPE_RIDER) {
            return response()->json([
                'success' => false,
                'message' => 'Only riders may access delivery history.',
            ], 403);
        }

        $validated = $request->validate([
            'month' => 'nullable|integer|between:1,12',
            'year' => 'nullable|integer|between:2000,2100',
            'status' => 'nullable|string|in:all,delivered,failed,cancelled',
        ]);
        $month = (int) ($validated['month'] ?? now()->month);
        $year = (int) ($validated['year'] ?? now()->year);
        $statusFilter = $validated['status'] ?? 'all';

        $orders = Order::query()
            ->whereHas('orderShops', fn ($query) => $query->where('rider_id', $rider->id))
            ->whereMonth('ordered_at', $month)
            ->whereYear('ordered_at', $year)
            ->with([
                'orderDetail.address' => fn ($query) => $query
                    ->withTrashed()
                    ->select('id', 'recipient_name'),
                'orderShops' => fn ($query) => $query
                    ->where('rider_id', $rider->id)
                    ->with([
                        'status:id,stat_description',
                        'proofsOfDelivery' => fn ($proofs) => $proofs
                            ->orderByDesc('updated_at')
                            ->orderByDesc('id'),
                    ]),
                'orderItems:id,order_id,shop_id,quantity',
            ])
            ->orderByDesc('ordered_at')
            ->orderByDesc('id')
            ->get();

        $data = $orders->map(function (Order $order) use ($statusFilter) {
            $legs = $order->orderShops->values();
            $outcome = $this->riderDeliveryHistoryOutcome($legs);

            if (! $outcome || ($statusFilter !== 'all' && $outcome['key'] !== $statusFilter)) {
                return null;
            }

            $shopIds = $legs->pluck('shop_id')
                ->map(fn ($shopId) => (int) $shopId)
                ->unique()
                ->values();
            $itemCount = $order->orderItems
                ->filter(fn (OrderItem $item) => $shopIds->contains((int) $item->shop_id))
                ->sum(fn (OrderItem $item) => (int) $item->quantity);

            return [
                'order_id' => (int) $order->id,
                'order_code' => $order->orderDetail?->order_code,
                'ordered_at' => $order->ordered_at?->toISOString(),
                'status' => $outcome,
                'recipient_name' => $order->orderDetail?->address?->recipient_name,
                'delivery_address' => $order->orderDetail?->shipping_address,
                'pickup_store_count' => $shopIds->count(),
                'item_count' => (int) $itemCount,
            ];
        })->filter()->values();

        return response()->json([
            'success' => true,
            'data' => $data,
            'count' => $data->count(),
            'filters' => [
                'month' => $month,
                'year' => $year,
                'status' => $statusFilter,
            ],
        ]);
    }

    /**
     * Fetch a presentation-ready delivery detail for the authenticated rider.
     */
    public function getRiderDelivery(Request $request, $orderId)
    {
        $rider = $request->user();
        if ($rider->user_type !== User::TYPE_RIDER) {
            return response()->json([
                'success' => false,
                'message' => 'Only riders may access delivery details.',
            ], 403);
        }

        $order = Order::query()
            ->whereHas('orderShops', function ($query) use ($rider) {
                $query->where('rider_id', $rider->id);
            })
            ->with([
                'orderDetail.address' => fn ($query) => $query
                    ->withTrashed()
                    ->select('id', 'recipient_name', 'contact_number'),
                'orderDetail.deliveryMethod:id,description',
                'orderShops' => fn ($query) => $query
                    ->where('rider_id', $rider->id)
                    ->with([
                        'shop:id,shop_name,shop_address',
                        'status:id,stat_description',
                        'logs' => fn ($logs) => $logs
                            ->whereIn('event', ['rider_assigned', 'status_changed'])
                            ->orderBy('created_at')
                            ->orderBy('id'),
                        'proofsOfDelivery.images',
                    ]),
            ])
            ->find($orderId);

        if (! $order || $order->orderShops->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Delivery not found.',
            ], 404);
        }

        $legs = $order->orderShops->values();
        $pickupLogsByLeg = $legs->mapWithKeys(fn (OrderShop $leg) => [
            $leg->id => $this->firstRiderDeliveryStatusLog($leg, 'In-Transit'),
        ]);
        $deliveredLogsByLeg = $legs->mapWithKeys(fn (OrderShop $leg) => [
            $leg->id => $this->firstRiderDeliveryStatusLog($leg, 'Delivered'),
        ]);

        $orderedLegs = $legs->sort(function (OrderShop $left, OrderShop $right) use ($pickupLogsByLeg) {
            $leftTimestamp = $pickupLogsByLeg->get($left->id)?->created_at?->getTimestamp();
            $rightTimestamp = $pickupLogsByLeg->get($right->id)?->created_at?->getTimestamp();

            if ($leftTimestamp === null && $rightTimestamp !== null) {
                return 1;
            }
            if ($leftTimestamp !== null && $rightTimestamp === null) {
                return -1;
            }
            if ($leftTimestamp !== $rightTimestamp) {
                return ($leftTimestamp ?? 0) <=> ($rightTimestamp ?? 0);
            }

            return (int) $left->id <=> (int) $right->id;
        })->values();

        $pickupStores = $orderedLegs->map(function (OrderShop $leg) use ($pickupLogsByLeg) {
            $statusLabel = $leg->status?->stat_description ?? 'Unknown';

            return [
                'order_shop_id' => (int) $leg->id,
                'shop_id' => (int) $leg->shop_id,
                'name' => $leg->shop?->shop_name,
                'address' => $leg->shop?->shop_address,
                'status' => [
                    'id' => $leg->order_status !== null ? (int) $leg->order_status : null,
                    'key' => $this->riderDeliveryStatusKey($statusLabel),
                    'label' => $statusLabel,
                ],
                'picked_up_at' => $pickupLogsByLeg->get($leg->id)?->created_at?->toISOString(),
            ];
        })->values();

        $allLogs = $legs->flatMap(fn (OrderShop $leg) => $leg->logs)->values();
        $acceptedLog = $allLogs
            ->where('event', 'rider_assigned')
            ->sortBy('created_at')
            ->first();
        $allPickedUp = $pickupLogsByLeg->every(fn ($log) => $log !== null);
        $outForDeliveryLog = $allPickedUp
            ? $pickupLogsByLeg->sortByDesc('created_at')->first()
            : null;
        $allDelivered = $legs->every(
            fn (OrderShop $leg) => $this->riderDeliveryStatusKey($leg->status?->stat_description) === 'delivered'
        );
        $allHaveDeliveredLog = $deliveredLogsByLeg->every(fn ($log) => $log !== null);
        $deliveredLog = $allDelivered && $allHaveDeliveredLog
            ? $deliveredLogsByLeg->sortByDesc('created_at')->first()
            : null;

        $timeline = collect([
            ['key' => 'received', 'label' => 'Received', 'occurred_at' => $order->ordered_at?->toISOString()],
            ['key' => 'accepted', 'label' => 'Accepted', 'occurred_at' => $acceptedLog?->created_at?->toISOString()],
            ['key' => 'out_for_delivery', 'label' => 'Out for Delivery', 'occurred_at' => $outForDeliveryLog?->created_at?->toISOString()],
            ['key' => 'delivered', 'label' => 'Delivered', 'occurred_at' => $deliveredLog?->created_at?->toISOString()],
        ])->map(fn (array $event) => array_merge($event, [
            'completed' => $event['occurred_at'] !== null,
        ]))->values();

        $proofGroups = $orderedLegs->flatMap(function (OrderShop $leg) {
            return $leg->proofsOfDelivery
                ->map(function ($proof) use ($leg) {
                    $images = $proof->images->values();
                    if ($images->isEmpty() && is_string($proof->image_path) && $proof->image_path !== '') {
                        $images = collect([(object) [
                            'id' => null,
                            'image_path' => $proof->image_path,
                            'sort_order' => 0,
                        ]]);
                    }

                    $isEmptyPendingProof = $this->riderDeliveryStatusKey($proof->status) === 'pending'
                        && $images->isEmpty()
                        && trim((string) $proof->remarks) === '';
                    if ($isEmptyPendingProof) {
                        return null;
                    }

                    return [
                        'id' => (int) $proof->id,
                        'order_shop_id' => (int) $leg->id,
                        'shop_id' => (int) $leg->shop_id,
                        'shop_name' => $leg->shop?->shop_name,
                        'status' => $proof->status,
                        'submitted_at' => $proof->updated_at?->toISOString(),
                        'remarks' => $proof->remarks,
                        'images' => $images->map(function ($image, int $index) {
                            $url = $image->image_path;
                            $path = parse_url($url, PHP_URL_PATH) ?: $url;
                            $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));

                            return [
                                'id' => $image->id !== null ? (int) $image->id : null,
                                'sort_order' => (int) $image->sort_order,
                                'display_name' => 'Image'.($index + 1).($extension !== '' ? '.'.$extension : ''),
                                'url' => $url,
                            ];
                        })->values(),
                    ];
                })
                ->filter()
                ->values();
        })->values();

        $address = $order->orderDetail?->address;
        $deliveryMethod = trim((string) $order->orderDetail?->deliveryMethod?->description);
        $contactNumber = trim((string) $address?->contact_number);

        return response()->json([
            'success' => true,
            'data' => [
                'order_id' => (int) $order->id,
                'order_code' => $order->orderDetail?->order_code,
                'ordered_at' => $order->ordered_at?->toISOString(),
                'status' => $this->aggregateRiderDeliveryStatus($legs),
                'customer_delivery' => [
                    'customer_name' => $address?->recipient_name,
                    'contact_number' => strcasecmp($deliveryMethod, 'Standard') === 0 && $contactNumber !== ''
                        ? $contactNumber
                        : null,
                    'drop_off_address' => $order->orderDetail?->shipping_address,
                ],
                'pickup_stores' => $pickupStores,
                'timeline' => $timeline,
                'proof_of_delivery' => [
                    'groups' => $proofGroups,
                ],
            ],
        ]);
    }

    /**
     * Atomically assign the requested ready shop legs to the authenticated rider.
     */
    public function accept(Request $request, $id)
    {
        $actor = $request->user();
        if ($actor->user_type !== User::TYPE_RIDER) {
            return response()->json([
                'success' => false,
                'message' => 'Only riders may accept orders for delivery.',
            ], 403);
        }

        $order = Order::query()->find($id);
        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'order_shop_ids' => 'required|array|min:1',
            'order_shop_ids.*' => 'required|integer|distinct|exists:order_shops,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors(),
            ], 422);
        }

        $result = $this->statusTransitions->acceptForDelivery(
            (int) $order->id,
            $validator->validated()['order_shop_ids'],
            $actor,
        );

        return response()->json([
            'success' => true,
            'message' => empty($result['newly_assigned_order_shop_ids'])
                ? 'Order was already accepted by this rider.'
                : 'Order accepted successfully.',
            'data' => $result,
        ]);
    }

    private function activeDeliveryStatusIds()
    {
        return OrderStatus::query()
            ->whereIn('stat_description', [
                'Ready for Delivery',
                'Ready for Drop off',
                'In-Transit',
            ])
            ->where('is_active', true)
            ->pluck('id');
    }

    private function firstRiderDeliveryStatusLog(OrderShop $leg, string $toStatus): ?OrderLog
    {
        return $leg->logs->first(function (OrderLog $log) use ($toStatus) {
            return $log->event === 'status_changed'
                && strcasecmp(trim((string) $log->to_status), $toStatus) === 0;
        });
    }

    private function aggregateRiderDeliveryStatus($legs): array
    {
        $statuses = $legs->map(function (OrderShop $leg) {
            $label = $leg->status?->stat_description ?? 'Unknown';

            return [
                'key' => $this->riderDeliveryStatusKey($label),
                'label' => $label,
            ];
        })->values();

        if ($statuses->pluck('key')->unique()->count() === 1) {
            return $statuses->first();
        }

        $activeStatuses = $statuses
            ->reject(fn (array $status) => in_array($status['key'], ['delivered', 'cancelled'], true))
            ->values();

        if ($activeStatuses->isEmpty()) {
            return ['key' => 'mixed', 'label' => 'Mixed'];
        }

        $ranks = [
            'pending' => 0,
            'preparing' => 1,
            'ready_for_pickup' => 2,
            'ready_for_delivery' => 2,
            'ready_for_drop_off' => 2,
            'in_transit' => 3,
        ];
        $lowestRank = $activeStatuses->min(fn (array $status) => $ranks[$status['key']] ?? 99);
        $leastProgressed = $activeStatuses->filter(
            fn (array $status) => ($ranks[$status['key']] ?? 99) === $lowestRank
        )->values();
        $readyKeys = ['ready_for_pickup', 'ready_for_delivery', 'ready_for_drop_off'];

        if ($leastProgressed->count() > 1
            && $leastProgressed->every(fn (array $status) => in_array($status['key'], $readyKeys, true))
        ) {
            return ['key' => 'ready_for_delivery', 'label' => 'Ready for Delivery'];
        }

        return $leastProgressed->first();
    }

    private function riderDeliveryHistoryOutcome($legs): ?array
    {
        $statusKeys = $legs->map(
            fn (OrderShop $leg) => $this->riderDeliveryStatusKey($leg->status?->stat_description)
        );

        if ($statusKeys->every(fn (string $status) => $status === 'delivered')) {
            return ['key' => 'delivered', 'label' => 'Delivered'];
        }

        $allTerminal = $statusKeys->every(
            fn (string $status) => in_array($status, ['delivered', 'cancelled'], true)
        );
        if ($allTerminal && $statusKeys->contains('cancelled')) {
            return ['key' => 'cancelled', 'label' => 'Cancelled'];
        }

        $hasFailedProof = $legs->contains(function (OrderShop $leg) {
            $latestProof = $leg->proofsOfDelivery->first();

            return $latestProof
                && $this->riderDeliveryStatusKey($latestProof->status) === 'failed';
        });

        return $hasFailedProof
            ? ['key' => 'failed', 'label' => 'Failed']
            : null;
    }

    private function riderDeliveryStatusKey(?string $status): string
    {
        $status = preg_replace('/[^a-z0-9]+/i', ' ', trim((string) $status)) ?? '';

        return Str::snake($status !== '' ? $status : 'unknown');
    }

    private function activeDeliveryCards(
        $orderShops,
        bool $includeRecipientContact = false,
        bool $includeDropOffCoordinates = false,
    ): array {
        $orderIds = $orderShops->pluck('order_id')->unique()->values()->all();
        $shopIds = $orderShops->pluck('shop_id')->unique()->values()->all();
        $addressColumns = ['id', 'recipient_name'];
        if ($includeRecipientContact) {
            $addressColumns[] = 'contact_number';
        }
        if ($includeDropOffCoordinates) {
            array_push($addressColumns, 'latitude', 'longitude');
        }

        $orderRelations = [
            'orderDetail.address' => fn ($query) => $query
                ->withTrashed()
                ->select($addressColumns),
        ];
        if ($includeRecipientContact) {
            $orderRelations[] = 'orderDetail.deliveryMethod:id,description';
        }

        $orders = Order::with($orderRelations)
            ->whereIn('id', $orderIds)
            ->orderByDesc('ordered_at')
            ->get();
        $shops = Shop::query()
            ->whereIn('id', $shopIds)
            ->get(['id', 'shop_name', 'shop_address', 'shop_lat', 'shop_long'])
            ->keyBy('id');
        $itemsByOrderAndShop = OrderItem::with('item')
            ->whereIn('order_id', $orderIds)
            ->whereIn('shop_id', $shopIds)
            ->get()
            ->groupBy(fn ($orderItem) => $orderItem->order_id.'_'.$orderItem->shop_id);
        $legsByOrder = $orderShops->groupBy('order_id');

        return $orders->map(function (Order $order) use (
            $itemsByOrderAndShop,
            $legsByOrder,
            $shops,
            $includeRecipientContact,
            $includeDropOffCoordinates,
        ) {
            $activeOrderShops = $legsByOrder->get($order->id, collect())
                ->map(function (OrderShop $orderShop) use ($itemsByOrderAndShop, $shops) {
                    $items = $itemsByOrderAndShop
                        ->get($orderShop->order_id.'_'.$orderShop->shop_id, collect())
                        ->map(function (OrderItem $orderItem) {
                            $data = $orderItem->toArray();
                            if (isset($data['item'])) {
                                $data['item']['item_images'] = $this->firstItemImageUrl(
                                    $data['item']['item_images'] ?? null
                                );
                            }

                            return $data;
                        })
                        ->values();

                    return [
                        'order_shop_id' => $orderShop->id,
                        'shop_id' => $orderShop->shop_id,
                        'order_status' => $orderShop->order_status,
                        'order_status_description' => $orderShop->status?->stat_description,
                        'shop' => $shops->get($orderShop->shop_id),
                        'items' => $items->all(),
                    ];
                })
                ->values();

            $card = [
                'order_id' => $order->id,
                'order_code' => $order->orderDetail?->order_code,
                'ordered_at' => $order->ordered_at?->toIso8601String(),
                'recipient_name' => $order->orderDetail?->address?->recipient_name,
                'delivery_address' => $order->orderDetail?->shipping_address,
                'pickup_store_count' => $activeOrderShops->pluck('shop_id')->unique()->count(),
                'item_count' => $activeOrderShops->sum(
                    fn (array $activeShop) => collect($activeShop['items'])->sum('quantity')
                ),
                'active_order_shops' => $activeOrderShops->all(),
            ];

            $address = $order->orderDetail?->address;
            if ($includeDropOffCoordinates) {
                $card['drop_off_coordinates'] = [
                    'latitude' => $address?->latitude !== null ? (float) $address->latitude : null,
                    'longitude' => $address?->longitude !== null ? (float) $address->longitude : null,
                ];
            }

            if ($includeRecipientContact) {
                $deliveryMethod = trim((string) $order->orderDetail?->deliveryMethod?->description);
                $recipientContact = trim((string) $address?->contact_number);
                if (strcasecmp($deliveryMethod, 'Standard') === 0 && $recipientContact !== '') {
                    $card['recipient_contact_number'] = $recipientContact;
                }
            }

            return $card;
        })->values()->all();
    }

    private function readyOrderCardResponse($orderShopsQuery)
    {
        $orderShops = $orderShopsQuery
            ->orderByDesc('created_at')
            ->get();

        if ($orderShops->isEmpty()) {
            return response()->json([
                'success' => true,
                'data' => [],
                'count' => 0,
            ]);
        }

        $orderIds = $orderShops->pluck('order_id')->unique()->values()->all();
        $shopIds = $orderShops->pluck('shop_id')->unique()->values()->all();

        $orders = Order::with([
            'orderDetail.address' => fn ($query) => $query
                ->withTrashed()
                ->select('id', 'recipient_name'),
        ])
            ->whereIn('id', $orderIds)
            ->orderByDesc('ordered_at')
            ->get();

        $shops = Shop::query()
            ->whereIn('id', $shopIds)
            ->get(['id', 'shop_name', 'shop_address', 'shop_lat', 'shop_long'])
            ->keyBy('id');

        $itemsByOrderAndShop = OrderItem::with('item')
            ->whereIn('order_id', $orderIds)
            ->whereIn('shop_id', $shopIds)
            ->get()
            ->groupBy(fn ($orderItem) => $orderItem->order_id.'_'.$orderItem->shop_id);

        $legsByOrder = $orderShops->groupBy('order_id');

        $data = $orders->map(function (Order $order) use ($itemsByOrderAndShop, $legsByOrder, $shops) {
            $availableOrderShops = $legsByOrder->get($order->id, collect())
                ->map(function (OrderShop $orderShop) use ($itemsByOrderAndShop, $shops) {
                    $items = $itemsByOrderAndShop
                        ->get($orderShop->order_id.'_'.$orderShop->shop_id, collect())
                        ->map(function (OrderItem $orderItem) {
                            $data = $orderItem->toArray();
                            if (isset($data['item'])) {
                                $data['item']['item_images'] = $this->firstItemImageUrl(
                                    $data['item']['item_images'] ?? null
                                );
                            }

                            return $data;
                        })
                        ->values();

                    return [
                        'order_shop_id' => $orderShop->id,
                        'shop_id' => $orderShop->shop_id,
                        'shop' => $shops->get($orderShop->shop_id),
                        'items' => $items->all(),
                    ];
                })
                ->values();

            return [
                'order_id' => $order->id,
                'order_code' => $order->orderDetail?->order_code,
                'ordered_at' => $order->ordered_at?->toIso8601String(),
                'recipient_name' => $order->orderDetail?->address?->recipient_name,
                'delivery_address' => $order->orderDetail?->shipping_address,
                'pickup_store_count' => $availableOrderShops->count(),
                'item_count' => $availableOrderShops->sum(
                    fn (array $availableShop) => collect($availableShop['items'])->sum('quantity')
                ),
                'available_order_shops' => $availableOrderShops->all(),
            ];
        })->values()->all();

        return response()->json([
            'success' => true,
            'data' => $data,
            'count' => count($data),
        ]);
    }

    private function orderShopCollectionResponse($orderShopsQuery)
    {
        $orderShops = $orderShopsQuery
            ->with('status')
            ->orderBy('created_at', 'desc')
            ->get();

        if ($orderShops->isEmpty()) {
            return response()->json([
                'success' => true,
                'data' => [],
                'count' => 0,
            ]);
        }

        $orderIds = $orderShops->pluck('order_id')->unique()->values()->all();
        $shopIds = $orderShops->pluck('shop_id')->unique()->values()->all();

        $orders = Order::with(['user', 'orderDetail.address:id,recipient_name,contact_number,latitude,longitude'])
            ->whereIn('id', $orderIds)
            ->get()
            ->keyBy('id');

        $shops = Shop::whereIn('id', $shopIds)->get()->keyBy('id');

        $orderItems = OrderItem::with('item')
            ->whereIn('order_id', $orderIds)
            ->get();

        $itemsByOrderAndShop = $orderItems->groupBy(function ($oi) {
            return $oi->order_id.'_'.$oi->shop_id;
        });

        $data = $orderShops->map(function ($os) use ($orders, $shops, $itemsByOrderAndShop) {
            $key = $os->order_id.'_'.$os->shop_id;
            $items = $itemsByOrderAndShop->get($key, collect())->values()->all();

            return [
                'order_shop_id' => $os->id,
                'order_id' => $os->order_id,
                'shop_id' => $os->shop_id,
                'rider_id' => $os->rider_id,
                'order_status' => $os->order_status,
                'order_status_description' => $os->status?->stat_description,
                'order' => $orders->get($os->order_id),
                'shop' => $shops->get($os->shop_id),
                'items' => $items,
            ];
        })->values()->all();

        return response()->json([
            'success' => true,
            'data' => $data,
            'count' => count($data),
        ]);
    }

    /**
     * Get order details joined with orders by user ID
     *
     * @param  int  $userId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getOrderDetailsByUser($userId, Request $request)
    {
        if ($response = $this->ensureSelfOrStaff($request, $userId)) {
            return $response;
        }

        $query = OrderDetail::join('orders', 'order_details.id', '=', 'orders.order_detail_id')
            ->where('orders.user_id', $userId)
            ->select(
                'order_details.*',
                'orders.id as order_id',
                'orders.user_id',
                DB::raw('(SELECT order_status FROM order_shops WHERE order_shops.order_id = orders.id LIMIT 1) as order_status'),
                'orders.ordered_at',
            );

        // Filter by order_status if provided (via order_shops)
        if ($request->has('order_status')) {
            $query->whereExists(function ($q) use ($request) {
                $q->select(DB::raw(1))
                    ->from('order_shops')
                    ->whereColumn('order_shops.order_id', 'orders.id')
                    ->where('order_shops.order_status', $request->order_status);
            });
        }

        // Filter by payment_status if provided
        if ($request->has('payment_status')) {
            $query->where('order_details.payment_status', $request->payment_status);
        }

        // Order by ordered_at descending (newest first)
        $query->orderBy('orders.ordered_at', 'desc');

        $orderDetails = $query->get();

        return response()->json([
            'success' => true,
            'data' => $orderDetails,
            'count' => $orderDetails->count(),
        ]);
    }

    /**
     * Create a new order with order details
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $data = $request->all();
        $user = $request->user();

        $validator = Validator::make($data, [
            // Optional: if sent, must match the authenticated user.
            'user_id' => 'sometimes|integer',
            'order_status' => 'nullable|integer|exists:order_status,id',
            'ordered_at' => 'nullable|date',

            // Order detail fields
            'order_code' => 'nullable|string|max:100|unique:order_details,order_code',
            'subtotal' => 'required|numeric|min:0',
            'total_amount' => 'required|numeric|min:0',
            'shipping_address' => 'required|string',
            'shipping_address_id' => 'required|exists:addresses,id',
            'order_instruction' => 'nullable|string',
            'delivery_method_id' => 'required|exists:delivery_method,id',
            'payment_method' => 'nullable|string|max:50',
            'voucher_code' => 'nullable|string|max:50',

            // Order items
            'items' => 'required|array|min:1',
            'items.*.cart_id' => 'required|distinct|exists:carts,id',
            'items.*.item_id' => 'required|exists:items,id',
            'items.*.shop_id' => 'required|exists:shops,id',
            'items.*.item_selling_option_id' => 'nullable|integer',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.price_at_purchase' => 'required|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($response = $this->rejectUserIdMismatch($request, $data['user_id'] ?? null)) {
            return $response;
        }

        $data['user_id'] = $this->authUserId($request);

        $address = Address::query()
            ->where('id', $data['shipping_address_id'])
            ->where('user_id', $data['user_id'])
            ->first();

        if (! $address) {
            return response()->json([
                'success' => false,
                'message' => 'Shipping address not found for this user.',
            ], 422);
        }

        $paymentMethod = $data['payment_method'] ?? null;
        if ($paymentMethod === null || $paymentMethod === '') {
            $paymentMethod = null;
        } elseif (is_string($paymentMethod)) {
            $trimmed = trim($paymentMethod);
            $paymentMethod = $trimmed === '' ? null : $trimmed;
        }

        $isCod = PaymentMethodType::isCod($paymentMethod);

        // Use database transaction to ensure atomicity and prevent race conditions
        $response = DB::transaction(function () use ($data, $paymentMethod, $isCod, $user, $address) {
            MobileCheckoutSetting::ensureOrderingIsOpen();

            $itemsById = Item::whereIn('id', array_column($data['items'], 'item_id'))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $cartIds = array_column($data['items'], 'cart_id');
            $ownedCarts = Cart::where('user_id', $user->id)
                ->where('status', 'active')->whereIn('id', $cartIds)
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            if ($ownedCarts->count() !== count($cartIds)) {
                return response()->json([
                    'success' => false,
                    'message' => 'One or more cart items do not belong to this user.',
                ], 403);
            }

            // Check inventory availability inside transaction to prevent race conditions
            $lockedItems = [];
            $shippingLines = [];
            $reservedStock = [];
            $serverSubtotal = 0.0;
            foreach ($data['items'] as $index => $item) {
                // Lock the item row for update to prevent concurrent modifications
                $itemModel = $itemsById->get($item['item_id']);

                if (! $itemModel || ! $itemModel->shopAgrivetIsActive()) {
                    return response()->json([
                        'success' => false,
                        'message' => $itemModel
                            ? "\"{$itemModel->item_name}\" is no longer available."
                            : 'Item not found',
                        'item_id' => $item['item_id'],
                    ], $itemModel ? 422 : 404);
                }

                $orderedQuantity = (int) $item['quantity'];
                $cart = $ownedCarts->get($item['cart_id']);
                if ((int) $cart->item_id !== (int) $itemModel->id || (int) $item['shop_id'] !== (int) $itemModel->shop_id) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'The cart line does not match the requested listing.']);
                }

                $option = \App\Services\ListingSellingOptions::resolve($itemModel, $cart->item_selling_option_id, true);
                if ($option && ! $cart->item_selling_option_id) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'Select a selling option again before checkout.']);
                }

                $shared = $option && $itemModel->stock_method === 'shared';
                $stockKey = $option && ! $shared ? 'option:' . $option->id : 'item:' . $itemModel->id;
                $used = $reservedStock[$stockKey] ?? 0;
                $perPurchase = $shared ? (int) round((float) $option->catalogOption->amount_per_purchase * 10000) : 1;
                $balance = $shared ? (int) round((float) $itemModel->shared_stock_quantity * 10000)
                    : ($option ? (int) $option->stock_quantity : (int) $itemModel->item_quantity);
                $availableQuantity = $option && \App\Services\ListingSellingOptions::available($itemModel, $option) === 0
                    ? 0 : intdiv(max(0, $balance - $used), $perPurchase);
                $result = $availableQuantity - $orderedQuantity;
                $reservedStock[$stockKey] = $used + $perPurchase * $orderedQuantity;
                $pricedItem = \App\Services\ListingSellingOptions::pricedItem($itemModel, $option);

                if ($result < 0) {
                    return response()->json([
                        'success' => false,
                        'message' => "Sorry, we don't have enough stock for \"{$itemModel->item_name}\". Only {$availableQuantity} item(s) available, but you requested {$orderedQuantity}.",
                        'item_id' => $item['item_id'],
                        'item_name' => $itemModel->item_name,
                        'available_quantity' => $availableQuantity,
                        'ordered_quantity' => $orderedQuantity,
                        'shortage' => abs($result),
                    ], 400);
                }

                $serverUnitPrice = $pricedItem->getEffectivePrice();
                $clientUnitPrice = (float) $item['price_at_purchase'];
                if (abs($serverUnitPrice - $clientUnitPrice) > 0.01) {
                    return response()->json([
                        'success' => false,
                        'message' => "Price for \"{$itemModel->item_name}\" has changed. Please refresh your cart.",
                        'item_id' => $item['item_id'],
                        'expected_price' => $serverUnitPrice,
                        'received_price' => $clientUnitPrice,
                    ], 422);
                }

                $serverSubtotal += $serverUnitPrice * $orderedQuantity;

                // Store locked item for later update
                $originalPrice = $pricedItem->getListPrice();
                $discountPercent = round($itemModel->getActiveDiscountPercent(), 2);

                $shippingLines[$index] = ['unit_price' => $serverUnitPrice, 'weight_kg' => $option?->catalogOption->delivery_weight_kg];
                $lockedItems[$index] = [
                    'option' => $option,
                    'shared' => $shared,
                    'stock_used' => $perPurchase * $orderedQuantity,
                    'model' => $itemModel,
                    'ordered_quantity' => $orderedQuantity,
                    'unit_price' => $serverUnitPrice,
                    'original_price' => $originalPrice,
                    'platform_fee_per_unit' => $pricedItem->getPlatformFeePerUnit(),
                    'discount_percent_at_purchase' => $discountPercent,
                    'item_name_at_purchase' => $itemModel->item_name,
                ];
            }

            $serverSubtotal = round($serverSubtotal, 2);
            $clientSubtotal = round((float) ($data['subtotal'] ?? 0), 2);
            if (abs($serverSubtotal - $clientSubtotal) > 0.01) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order subtotal does not match current item prices.',
                    'expected_subtotal' => $serverSubtotal,
                    'received_subtotal' => $clientSubtotal,
                ], 422);
            }

            $lineItems = $this->deliveryFeeService->buildLineItems($data['items'], $itemsById, $shippingLines);

            $shopIds = array_values(array_unique(array_column($data['items'], 'shop_id')));
            $shops = Shop::whereIn('id', $shopIds)->get()->keyBy('id');

            $settings = $this->deliveryFeeService->resolveSettings();

            $feeResult = $this->deliveryFeeService->calculate(
                $settings,
                $lineItems,
                $shops,
                (int) $data['delivery_method_id'],
                $user,
            );

            if ($feeResult['success'] !== true) {
                return response()->json([
                    'success' => false,
                    'message' => $feeResult['message'] ?? 'Unable to calculate delivery fees.',
                ], 422);
            }

            $voucherResult = $this->voucherService->apply(
                $data['voucher_code'] ?? null,
                (int) $user->id,
                $serverSubtotal,
                $feeResult,
            );

            if ($voucherResult['success'] !== true) {
                return response()->json([
                    'success' => false,
                    'message' => $voucherResult['message'] ?? 'Unable to apply voucher.',
                ], 422);
            }

            $clientTotal = round((float) ($data['total_amount'] ?? 0), 2);
            $expectedTotal = (float) $voucherResult['total_amount'];
            if (abs($clientTotal - $expectedTotal) > 0.01) {
                return response()->json([
                    'success' => false,
                    'message' => 'Total amount does not match server-calculated delivery fees.',
                    'expected_total' => $expectedTotal,
                    'received_total' => $clientTotal,
                    'fee_breakdown' => array_merge($feeResult, [
                        'voucher_discount_amount' => $voucherResult['voucher_discount_amount'],
                        'voucher_code' => $voucherResult['voucher_code'],
                        'voucher_id' => $voucherResult['voucher_id'],
                        'shipping_fee' => $voucherResult['shipping_fee'],
                        'total_amount' => $voucherResult['total_amount'],
                    ]),
                ], 422);
            }

            // Create order detail first
            $orderDetailData = [
                'order_code' => $data['order_code'] ?? '#ORD-'.strtoupper(Str::random(10)),
                'checkout_is_cod' => $isCod,
                'payment_snapshot' => [
                    'subtotal_minor' => \App\Services\FarmCheckoutService::cents($serverSubtotal),
                    'fees_minor' => \App\Services\FarmCheckoutService::cents($feeResult['delivery_base_fee'])
                        + \App\Services\FarmCheckoutService::cents($feeResult['delivery_km_fee'])
                        + \App\Services\FarmCheckoutService::cents($feeResult['heavy_surcharge'])
                        + \App\Services\FarmCheckoutService::cents($feeResult['multi_store_fee'])
                        + \App\Services\FarmCheckoutService::cents($feeResult['mov_penalty_fee']),
                ],
                'subtotal' => $serverSubtotal,
                'shipping_fee' => $voucherResult['shipping_fee'],
                'delivery_base_fee' => $feeResult['delivery_base_fee'],
                'delivery_km_fee' => $feeResult['delivery_km_fee'],
                'delivery_distance_km' => $feeResult['delivery_distance_km'],
                'is_reduced_base' => $feeResult['is_reduced_base'],
                'heavy_surcharge' => $feeResult['heavy_surcharge'],
                'heavy_surcharge_units' => $feeResult['heavy_surcharge_units'],
                'total_weight_kg' => $feeResult['total_weight_kg'],
                'multi_store_fee' => $feeResult['multi_store_fee'],
                'mov_penalty_fee' => $feeResult['mov_penalty_fee'],
                'total_amount' => $expectedTotal,
                'address_id' => $address->id,
                'shipping_address' => $address->full_address,
                'order_instruction' => $data['order_instruction'] ?? null,
                'delivery_method_id' => $data['delivery_method_id'],
                'payment_method' => $paymentMethod ?? null,
                // Payment state is server-controlled and is only promoted to
                // paid after PayMongo confirms the checkout.
                'payment_status' => 'pending',
                'voucher_id' => $voucherResult['voucher_id'],
                'voucher_code' => $voucherResult['voucher_code'],
                'voucher_discount_amount' => $voucherResult['voucher_discount_amount'],
            ];

            $orderDetail = OrderDetail::create($orderDetailData);

            // Create order (order_status and rider_id live on order_shops only)
            $pendingStatus = OrderStatus::where('stat_description', 'Pending')->first();
            $pendingStatusId = $pendingStatus ? $pendingStatus->id : 1;

            $orderData = [
                'user_id' => $user->id,
                'order_detail_id' => $orderDetail->id,
                'ordered_at' => $data['ordered_at'] ?? now(),
            ];

            $order = Order::create($orderData);

            // COD has no delayed PayMongo gate — finalize usage at create.
            // Online payments record usage only after successful payment.
            if ($voucherResult['voucher'] !== null && $isCod) {
                $this->voucherService->recordUsage(
                    $voucherResult['voucher'],
                    (int) $user->id,
                    $order->id,
                    (float) $voucherResult['voucher_discount_amount'],
                );
            }

            // Create order items and update item inventory
            if (isset($data['items']) && is_array($data['items'])) {
                foreach ($data['items'] as $index => $item) {
                    $locked = $lockedItems[$index];
                    $option = $locked['option'];
                    $catalogOption = $option?->catalogOption;
                    $unitPrice = $locked['unit_price']
                        ?? Item::find($item['item_id'])?->getEffectivePrice()
                        ?? (float) $item['price_at_purchase'];
                    $originalPrice = $locked['original_price'] ?? $unitPrice;
                    $discountPercent = $locked['discount_percent_at_purchase'] ?? 0;
                    $platformFeePerUnit = $locked['platform_fee_per_unit'] ?? 0;
                    $itemName = $locked['item_name_at_purchase']
                        ?? Item::find($item['item_id'])?->item_name
                        ?? '';

                    $quantity = (int) $item['quantity'];

                    OrderItem::create([
                        'order_id' => $order->id,
                        'item_id' => (int) $item['item_id'],
                        'shop_id' => (int) $item['shop_id'],
                        'item_name_at_purchase' => $itemName,
                        'item_selling_option_id' => $option?->id,
                        'selling_option_label_at_purchase' => $catalogOption?->label,
                        'amount_per_purchase_snapshot' => $catalogOption?->amount_per_purchase,
                        'amount_unit_snapshot' => $catalogOption?->amount_unit,
                        'delivery_weight_kg_at_purchase' => $catalogOption?->delivery_weight_kg,
                        'stock_method_at_purchase' => $option ? $locked['model']->stock_method : null,
                        'quantity' => $quantity,
                        'price_at_purchase' => (float) $unitPrice,
                        'original_price' => (float) $originalPrice,
                        'platform_fee' => round($platformFeePerUnit * $quantity, 2),
                        'discount_percent_at_purchase' => (float) $discountPercent,
                        'item_status' => 1,
                    ]);

                    // Update item quantity and sold_count using locked item
                    $itemModel = $locked['model'];
                    if ($locked['shared']) {
                        $itemModel->shared_stock_quantity -= $locked['stock_used'] / 10000;
                    } elseif ($option) {
                        $option->decrement('stock_quantity', $quantity);
                    } else {
                        $itemModel->item_quantity -= $quantity;
                    }
                    $itemModel->sold_count += $quantity;
                    if ($option) {
                        \App\Services\ListingSellingOptions::refreshListingSummary($itemModel);
                    } else {
                        $itemModel->save();
                    }
                }

                // Populate order_shops: one entry per unique shop_id in this order
                $uniqueShopIds = array_values(array_unique(array_column($data['items'], 'shop_id')));
                $now = now();
                $orderShopRows = array_map(function ($shopId) use ($order, $pendingStatusId, $now) {
                    return [
                        'order_id' => $order->id,
                        'shop_id' => (int) $shopId,
                        'rider_id' => null,
                        'order_status' => $pendingStatusId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }, $uniqueShopIds);
                if (! empty($orderShopRows)) {
                    DB::table('order_shops')->insert($orderShopRows);
                    app(\App\Services\OrderRealtimeService::class)->shopOrder((int) $order->id);

                    OrderShop::query()
                        ->where('order_id', $order->id)
                        ->with('status')
                        ->get()
                        ->each(fn (OrderShop $orderShop) => $this->statusTransitions->createInitialLog($orderShop, $user));
                }
            }

            // Update cart items status to 'co' (checked out) for ordered items
            // Only update items that are not already 'co'
            // Extract cart_ids and item_ids from items array
            $cartIds = array_column($data['items'], 'cart_id');
            $orderedItemIds = array_column($data['items'], 'item_id');

            // Update carts that match user_id, cart_id, and item_id
            Cart::where('user_id', $user->id)
                ->whereIn('id', $cartIds)
                ->whereIn('item_id', $orderedItemIds)
                ->where('status', '!=', 'co')
                ->update(['status' => 'co']);

            // Load relationships (include orderShops for appended order_status/rider_id in response)
            $order->load(['user', 'orderDetail', 'orderItems', 'orderShops']);

            if ($isCod) {
                Notification::createForUser(
                    $user->id,
                    'order_placed',
                    'Order Placed Successfully',
                    "Your order {$orderDetail->order_code} has been placed successfully. Total amount: ₱".number_format($orderDetail->total_amount, 2),
                    Notification::CATEGORY_ORDER,
                    $order,
                    [
                        'order_id' => $order->id,
                        'order_code' => $orderDetail->order_code,
                        'total_amount' => $orderDetail->total_amount,
                        'items_count' => count($data['items']),
                    ],
                    "/orders/{$order->id}"
                );
            }

            $responseData = [
                'success' => true,
                'message' => 'Order created successfully',
                'data' => $order,
            ];

            if (! $isCod) {
                Payment::create([
                    'order_id' => $order->id, 'owner_user_id' => $user->id, 'purpose' => 'order',
                    'attempt_key' => (string) Str::uuid(), 'amount' => $expectedTotal,
                    'currency' => 'PHP', 'status' => 'awaiting_session', 'provider' => 'paymongo',
                ]);

                Notification::createForUser(
                    $user->id,
                    'payment_pending',
                    'Payment Pending',
                    "Your order {$orderDetail->order_code} has been created. Please complete your payment to proceed.",
                    Notification::CATEGORY_PAYMENT,
                    $order,
                    [
                        'order_id' => $order->id,
                        'order_code' => $orderDetail->order_code,
                        'total_amount' => $orderDetail->total_amount,
                        'items_count' => count($data['items']),
                        'payment_status' => 'pending',
                    ],
                    "/orders/{$order->id}"
                );

                SendPendingPaymentReminder::dispatch((int) $order->id)
                    ->delay(now()->addMinutes(15))
                    ->afterCommit();

            }

            return response()->json($responseData, 201);
        });
        if ($response->getStatusCode() === 201 && ! $isCod) {
            $body = $response->getData(true);
            $session = app(\App\Services\RegularPaymentService::class)->session(Order::findOrFail($body['data']['id']));
            $body['checkout_url'] = $session['checkout_url'];
            $body['session_id'] = $session['session_id'];
            $body['total_amount'] = $session['total_amount'];
            $body['payment_session_status'] = $session['status'];
            $response->setData($body);
        }

        return $response;
    }

    /**
     * Calculate order delivery fees without persisting anything.
     */
    public function calculateFee(Request $request)
    {
        $data = $request->all();
        $user = $request->user();

        $validator = Validator::make($data, [
            // Optional: if sent, must match the authenticated user.
            'user_id' => 'sometimes|integer',
            'delivery_method_id' => 'required|exists:delivery_method,id',
            'shipping_address_id' => 'required|exists:addresses,id',
            'voucher_code' => 'nullable|string|max:50',
            'items' => 'required|array|min:1',
            'items.*.item_id' => 'required|exists:items,id',
            'items.*.shop_id' => 'required|exists:shops,id',
            'items.*.item_selling_option_id' => 'nullable|integer',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.price_at_purchase' => 'required|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($response = $this->rejectUserIdMismatch($request, $data['user_id'] ?? null)) {
            return $response;
        }

        $addressBelongsToUser = Address::query()
            ->where('id', $data['shipping_address_id'])
            ->where('user_id', $user->id)
            ->exists();

        if (! $addressBelongsToUser) {
            return response()->json([
                'success' => false,
                'message' => 'Shipping address not found for this user.',
            ], 422);
        }

        $itemIds = array_column($data['items'], 'item_id');
        $items = Item::whereIn('id', $itemIds)->get()->keyBy('id');

        $shippingLines = [];
        foreach ($data['items'] as $index => $entry) {
            $itemModel = $items->get($entry['item_id']);
            if (! $itemModel || (int) $entry['shop_id'] !== (int) $itemModel->shop_id) {
                throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'The requested shop does not match the listing.']);
            }
            $option = \App\Services\ListingSellingOptions::resolve($itemModel, $entry['item_selling_option_id'] ?? null);
            $unitPrice = \App\Services\ListingSellingOptions::pricedItem($itemModel, $option)->getEffectivePrice();
            $shippingLines[$index] = ['unit_price' => $unitPrice, 'weight_kg' => $option?->catalogOption->delivery_weight_kg];

            if ($itemModel && abs($unitPrice - (float) $entry['price_at_purchase']) > 0.01) {
                return response()->json([
                    'success' => false,
                    'message' => 'One or more item prices have changed. Please refresh your cart.',
                    'item_id' => $entry['item_id'],
                    'expected_price' => $unitPrice,
                    'received_price' => (float) $entry['price_at_purchase'],
                ], 422);
            }
        }

        $lineItems = $this->deliveryFeeService->buildLineItems($data['items'], $items, $shippingLines);
        $shopIds = array_values(array_unique(array_column($data['items'], 'shop_id')));
        $shops = Shop::whereIn('id', $shopIds)->get()->keyBy('id');

        $settings = $this->deliveryFeeService->resolveSettings();

        $feeResult = $this->deliveryFeeService->calculate(
            $settings,
            $lineItems,
            $shops,
            (int) $data['delivery_method_id'],
            $user,
        );

        if ($feeResult['success'] !== true) {
            return response()->json([
                'success' => false,
                'message' => $feeResult['message'] ?? 'Unable to calculate delivery fees.',
            ], 422);
        }

        $voucherResult = $this->voucherService->apply(
            $data['voucher_code'] ?? null,
            (int) $user->id,
            (float) $feeResult['subtotal'],
            $feeResult,
        );

        if ($voucherResult['success'] !== true) {
            return response()->json([
                'success' => false,
                'message' => $voucherResult['message'] ?? 'Unable to apply voucher.',
            ], 422);
        }

        return response()->json(array_merge($feeResult, [
            'voucher_id' => $voucherResult['voucher_id'],
            'voucher_code' => $voucherResult['voucher_code'],
            'voucher_discount_amount' => $voucherResult['voucher_discount_amount'],
            'shipping_fee' => $voucherResult['shipping_fee'],
            'total_amount' => $voucherResult['total_amount'],
        ]));
    }

    /**
     * Update an existing order and/or order details
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id)
    {
        $order = Order::with(['orderDetail', 'orderShops'])->find($id);

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found',
            ], 404);
        }

        if ($response = $this->forbidUnlessOrderAccess($request, $order)) {
            return $response;
        }

        abort_if($order->isFarmOrder(), 409, 'Use farm order endpoints to update a farm order.');

        $protected = ['subtotal', 'shipping_fee', 'total_amount', 'payment_method', 'delivery_method_id',
            'delivery_base_fee', 'delivery_km_fee', 'heavy_surcharge', 'multi_store_fee', 'mov_penalty_fee',
            'voucher_id', 'voucher_code', 'voucher_discount_amount', 'checkout_is_cod', 'payment_snapshot'];
        foreach ($protected as $field) {
            if (! $request->exists($field)) {
                continue;
            }
            $stored = $order->orderDetail?->getAttribute($field);
            $incoming = $request->input($field);
            $unchanged = is_scalar($incoming) && is_scalar($stored)
                ? (is_numeric($incoming) && is_numeric($stored) ? (string) $incoming == (string) $stored : (string) $incoming === (string) $stored)
                : $incoming === $stored;
            if (! $unchanged) {
                throw \Illuminate\Validation\ValidationException::withMessages([$field => 'This field is managed by checkout and cannot be changed.']);
            }
            $request->request->remove($field);
            if ($request->isJson()) {
                $request->json()->remove($field);
            }
        }

        if ($request->has('order_status')) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => [
                    'order_status' => ['Use PUT /api/orders/{id}/status for order status transitions.'],
                ],
            ], 422);
        }

        if ($request->has('payment_status')) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => [
                    'payment_status' => ['Payment status is managed by the payment provider.'],
                ],
            ], 422);
        }

        if ($request->has('rider_id') && ! $this->isStaff($request->user())) {
            return response()->json([
                'success' => false,
                'message' => 'Only staff may reassign an order rider. Riders must use POST /api/orders/{id}/accept.',
            ], 403);
        }

        // Only staff may reassign the order to another user.
        if ($request->has('user_id') && ! $this->isStaff($request->user())) {
            if ($response = $this->rejectUserIdMismatch($request, $request->input('user_id'))) {
                return $response;
            }
            $request->request->remove('user_id');
        }

        $validator = Validator::make($request->all(), [
            // Order fields (rider_id applies to order_shops)
            'user_id' => 'sometimes|exists:users,id',
            'rider_id' => 'nullable|exists:users,id',
            'ordered_at' => 'nullable|date',

            // Order detail fields
            'order_code' => 'sometimes|string|max:100|unique:order_details,order_code,'.$order->order_detail_id,
            'subtotal' => 'sometimes|numeric|min:0',
            'shipping_fee' => 'nullable|numeric|min:0',
            'total_amount' => 'sometimes|numeric|min:0',
            'shipping_address' => 'sometimes|string',
            'order_instruction' => 'nullable|string',
            'delivery_method_id' => 'sometimes|exists:delivery_method,id',
            'payment_method' => 'sometimes|string|max:50',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors(),
            ], 422);
        }

        // Update order detail if any order detail fields are provided
        $orderDetailFields = [
            'order_code', 'subtotal', 'shipping_fee', 'total_amount',
            'shipping_address', 'order_instruction', 'delivery_method_id', 'payment_method',
        ];

        $orderDetailData = [];
        foreach ($orderDetailFields as $field) {
            if ($request->has($field)) {
                $orderDetailData[$field] = $request->$field;
            }
        }

        if (! empty($orderDetailData) && $order->orderDetail) {
            $order->orderDetail->update($orderDetailData);
        }

        // Update order if any order fields are provided (order_status and rider_id live on order_shops)
        $orderFields = ['user_id', 'ordered_at'];
        $orderUpdateData = [];
        foreach ($orderFields as $field) {
            if ($request->has($field)) {
                $orderUpdateData[$field] = $request->$field;
            }
        }

        if (! empty($orderUpdateData)) {
            $order->update($orderUpdateData);
        }

        // Update rider_id on all order_shops for this order.
        $order->load('orderShops');
        if ($request->has('rider_id')) {
            $this->statusTransitions->assignRiderToOrder(
                (int) $order->id,
                $request->rider_id === null ? null : (int) $request->rider_id,
            );
        }

        // Load relationships
        $order->load(['user', 'orderDetail', 'orderItems', 'orderShops']);

        return response()->json([
            'success' => true,
            'message' => 'Order updated successfully',
            'data' => $order,
        ]);
    }

    /**
     * Update order status by order ID
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateStatus(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|integer|exists:order_status,id',
            'shop_id' => 'required|integer|exists:shops,id',
            'notes' => 'nullable|string|max:1000',
            'force' => 'sometimes|boolean',
            'reason' => 'nullable|string|max:1000|required_if:force,true',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors(),
            ], 422);
        }

        $order = Order::with('orderShops')->find($id);

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found',
            ], 404);
        }

        $orderShop = $order->orderShops->where('shop_id', $request->shop_id)->first();
        if (! $orderShop) {
            return response()->json([
                'success' => false,
                'message' => 'The selected shop does not belong to this order.',
            ], 422);
        }

        $result = $this->statusTransitions->transition(
            $orderShop,
            (int) $request->status,
            $request->user(),
            [
                'notes' => $request->input('notes'),
                'force' => $request->boolean('force'),
                'reason' => $request->input('reason'),
                'source' => 'api',
            ],
        );

        // Load relationships
        $order->load(['user', 'orderDetail', 'orderItems', 'orderShops']);

        return response()->json([
            'success' => true,
            'message' => $result['changed']
                ? 'Order status updated successfully'
                : 'Order status is already up to date',
            'changed' => $result['changed'],
            'data' => $order,
        ]);
    }

    public function history(Request $request, $id)
    {
        $request->validate([
            'shop_id' => 'nullable|integer|exists:shops,id',
        ]);

        $order = Order::with(['orderShops.shop'])->find($id);
        if (! $order) {
            return response()->json(['success' => false, 'message' => 'Order not found'], 404);
        }

        $user = $request->user();
        $visibleLegs = $order->orderShops->filter(function (OrderShop $leg) use ($order, $user) {
            if ($this->isStaff($user) || (int) $order->user_id === (int) $user->id) {
                return true;
            }

            if ($user->user_type === User::TYPE_RIDER) {
                return $leg->rider_id !== null && (int) $leg->rider_id === (int) $user->id;
            }

            return $this->statusTransitions->userManagesShop($user, $leg);
        });

        if ($request->filled('shop_id')) {
            $visibleLegs = $visibleLegs->where('shop_id', (int) $request->shop_id);
        }

        if ($visibleLegs->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'You are not authorized to access this order history.',
            ], 403);
        }

        $visibleLegIds = $visibleLegs->pluck('id')->map(fn ($value) => (int) $value)->all();
        $includeLegacyOrderLogs = $this->isStaff($user) || (int) $order->user_id === (int) $user->id;

        $logs = OrderLog::query()
            ->with([
                'orderShop.shop:id,shop_name',
                'user:id,user_detail_id,user_type',
                'user.userDetail:id,first_name,last_name',
            ])
            ->where('order_id', $order->id)
            ->where(function ($query) use ($visibleLegIds, $includeLegacyOrderLogs) {
                $query->whereIn('order_shop_id', $visibleLegIds);
                if ($includeLegacyOrderLogs) {
                    $query->orWhereNull('order_shop_id');
                }
            })
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'order_id' => (int) $order->id,
                'events' => $logs->map(function (OrderLog $log) {
                    $detail = $log->user?->userDetail;
                    $actorName = $detail
                        ? trim(($detail->first_name ?? '').' '.($detail->last_name ?? ''))
                        : null;
                    $safeMetadata = collect($log->metadata ?? [])->except([
                        'ip_address', 'user_agent', 'request_headers',
                    ])->all();

                    return [
                        'id' => (int) $log->id,
                        'order_shop_id' => $log->order_shop_id ? (int) $log->order_shop_id : null,
                        'shop' => $log->orderShop?->shop ? [
                            'id' => (int) $log->orderShop->shop->id,
                            'name' => $log->orderShop->shop->shop_name,
                        ] : null,
                        'event' => $log->event,
                        'from_status' => $log->from_status,
                        'to_status' => $log->to_status,
                        'actor' => $log->user ? [
                            'id' => (int) $log->user->id,
                            'name' => is_string($actorName) && $actorName !== ''
                                ? $actorName
                                : 'User #'.$log->user->id,
                            'role' => $log->user->user_type,
                        ] : null,
                        'notes' => $log->notes,
                        'metadata' => $safeMetadata,
                        'occurred_at' => $log->created_at?->toISOString(),
                    ];
                })->values(),
            ],
        ]);
    }

    /**
     * Delete an order
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy(Request $request, $id)
    {
        $order = Order::with(['orderDetail', 'orderShops'])->find($id);

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found',
            ], 404);
        }

        if ($response = $this->forbidUnlessOrderAccess($request, $order)) {
            return $response;
        }

        abort_if($order->isFarmOrder(), 409, 'Use the farm order cancellation endpoint.');

        // Update all order_shops for this order to Cancelled status
        $cancelledStatusId = OrderStatus::whereIn('stat_description', ['Cancelled', 'cancelled'])->value('id');
        if (! $cancelledStatusId) {
            return response()->json([
                'success' => false,
                'message' => 'Cancelled status not found',
            ], 404);
        }
        DB::transaction(function () use ($order, $cancelledStatusId, $request) {
            foreach ($order->orderShops as $orderShop) {
                $this->statusTransitions->transition(
                    $orderShop,
                    (int) $cancelledStatusId,
                    $request->user(),
                    [
                        'notes' => $request->input('reason', 'Cancelled by customer.'),
                        'source' => 'api_cancellation',
                    ],
                );
            }
        });

        $order->load(['user', 'orderDetail', 'orderItems', 'orderShops']);

        // Create notification for order cancellation
        Notification::createForUser(
            $order->user_id,
            'order_cancelled',
            'Order Cancelled',
            "Your order {$order->orderDetail->order_code} has been cancelled.",
            Notification::CATEGORY_ORDER,
            $order,
            [
                'order_id' => $order->id,
                'order_code' => $order->orderDetail->order_code,
                'total_amount' => $order->orderDetail->total_amount,
            ],
            "/orders/{$order->id}"
        );

        return response()->json([
            'success' => true,
            'message' => 'Order cancelled successfully',
            'data' => $order,
        ]);
    }

    /**
     * First image URL from an item_images value (array or JSON string).
     */
    private function firstItemImageUrl(mixed $itemImages): ?string
    {
        if ($itemImages === null || $itemImages === '') {
            return null;
        }

        $decoded = is_string($itemImages) ? json_decode($itemImages, true) : $itemImages;
        if (! is_array($decoded) || $decoded === []) {
            return is_string($itemImages) ? $itemImages : null;
        }

        $first = $decoded[0];
        if (is_string($first)) {
            return $first;
        }
        if (is_array($first)) {
            return $first['url'] ?? $first['path'] ?? null;
        }

        return null;
    }
}
