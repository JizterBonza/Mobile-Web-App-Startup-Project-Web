<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\EnsuresApiOwnership;
use App\Models\Cart;
use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CartController extends Controller
{
    use EnsuresApiOwnership;

    /** Cart select: exclude status, created_at, updated_at */
    private const CART_SELECT = ['id', 'user_id', 'item_id', 'quantity', 'price_snapshot', 'item_selling_option_id'];

    /** Item select: exclude item_status, created_at, updated_at */
    private const ITEM_SELECT = ['id', 'shop_id', 'product_catalog_id', 'item_name', 'item_description', 'item_price', 'discount_percent', 'discount_type', 'discount_expires_at', 'item_quantity', 'category', 'item_images', 'average_rating', 'total_reviews', 'sold_count', 'weight', 'metric', 'is_bundle', 'stock_method', 'shared_stock_quantity', 'shared_stock_unit'];

    /** Shop select: exclude shop_status, created_at, updated_at */
    private const SHOP_SELECT = ['id', 'agrivet_id', 'zone_id', 'shop_name', 'shop_description', 'shop_address', 'shop_city', 'shop_postal_code', 'shop_province', 'shop_lat', 'shop_long', 'contact_number', 'average_rating', 'total_reviews'];

    /** Eager load for cart response with constrained columns */
    private function cartWith(bool $includeUser = true): array
    {
        $with = [
            'item:' . implode(',', self::ITEM_SELECT),
            'item.shop:' . implode(',', self::SHOP_SELECT),
            'item.shop.zone:id,name,is_cod',
            'sellingOption.catalogOption',
        ];

        if ($includeUser) {
            $with[] = 'user';
        }

        return $with;
    }

    private function buildDiscountDetails(Item $item): ?array
    {
        $discountPercent = $item->getActiveDiscountPercent();

        if ($discountPercent <= 0) {
            return null;
        }

        return [
            'original_price' => number_format($item->getListPrice(), 2, '.', ''),
            'discounted_price' => number_format($item->getEffectivePrice(), 2, '.', ''),
            'discount_percent' => number_format($discountPercent, 2, '.', ''),
            'discount_type' => $item->discount_type,
            'discount_expires_at' => $item->discount_type === 'timed'
                ? $item->discount_expires_at
                : null,
        ];
    }

    private function formatCart(Cart $cart): array
    {
        $item = $cart->relationLoaded('item') ? $cart->item : null;
        $option = $cart->sellingOption;
        $item = $item ? \App\Services\ListingSellingOptions::pricedItem($item, $option) : null;
        $discountedPrice = $item ? $item->getEffectivePrice() : null;
        $discountDetails = $item ? $this->buildDiscountDetails($item) : null;
        $discountStatus = $discountDetails !== null ? 'active' : 'inactive';

        $data = [
            'id' => $cart->id,
            'user_id' => $cart->user_id,
            'item_id' => $cart->item_id,
            'quantity' => $cart->quantity,
            'item_selling_option_id' => $cart->item_selling_option_id,
            'selling_option_label' => $option?->catalogOption?->label,
            'selling_option_available' => $option
                ? $option->is_enabled && $option->catalogOption?->is_active && $item
                    && \App\Services\ListingSellingOptions::available($item, $option) >= $cart->quantity
                : ! $item?->stock_method,
            'price_snapshot' => $cart->price_snapshot,
            'discounted_price' => $discountedPrice,
            'discount_status' => $discountStatus,
            'discount_details' => $discountDetails,
        ];

        if ($item) {
            $itemData = $item->toArray();
            unset($itemData['active_discount_log']);
            if ($option && $option->catalogOption) {
                $itemData['weight'] = $option->catalogOption->delivery_weight_kg;
                $itemData['metric'] = 'kg';
                $itemData['item_quantity'] = \App\Services\ListingSellingOptions::available($item, $option);
            }
            $itemData['item_images'] = $this->firstItemImageUrl($itemData['item_images'] ?? null);
            $data['item'] = $itemData;
        }

        if ($cart->relationLoaded('user') && $cart->user) {
            $data['user'] = $cart->user->toArray();
        }

        return $data;
    }

    private function formatCarts($carts): array
    {
        return $carts->map(fn (Cart $cart) => $this->formatCart($cart))->values()->all();
    }

    public function index(Request $request)
    {
        if ($response = $this->rejectUserIdMismatch($request, $request->input('user_id'))) {
            return $response;
        }

        $userId = $this->authUserId($request);

        $query = Cart::select(self::CART_SELECT)
            ->with($this->cartWith())
            ->where('user_id', $userId)
            ->whereHas('item.shop', fn ($shop) => $shop->whereAgrivetIsActive());

        if ($request->has('status')) {
            $query->where('status', $request->status);
        } else {
            $query->where('status', 'active');
        }

        $query->orderBy('created_at', 'desc');

        $carts = $query->get();

        return response()->json([
            'success' => true,
            'data' => $this->formatCarts($carts),
            'count' => $carts->count()
        ]);
    }

    public function show(Request $request, $id)
    {
        $cart = Cart::select(self::CART_SELECT)
            ->with($this->cartWith())
            ->find($id);

        if (! $cart || ! $cart->item?->shopAgrivetIsActive()) {
            return response()->json([
                'success' => false,
                'message' => 'Cart item not found'
            ], 404);
        }

        if ($response = $this->ensureResourceOwner($request, $cart->user_id)) {
            return $response;
        }

        return response()->json([
            'success' => true,
            'data' => $this->formatCart($cart)
        ]);
    }

    public function getByUser(Request $request, $userId)
    {
        if ($response = $this->ensureSelfOrStaff($request, $userId)) {
            return $response;
        }

        $carts = Cart::select(self::CART_SELECT)
            ->with($this->cartWith(false))
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->whereHas('item.shop', fn ($shop) => $shop->whereAgrivetIsActive())
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $this->formatCarts($carts),
            'count' => $carts->count()
        ]);
    }

    public function countByUser(Request $request, $userId)
    {
        if ($response = $this->ensureSelfOrStaff($request, $userId)) {
            return $response;
        }

        $count = Cart::where('user_id', $userId)
            ->where('status', 'active')
            ->whereHas('item.shop', fn ($shop) => $shop->whereAgrivetIsActive())
            ->count();

        return response()->json([
            'success' => true,
            'count' => $count,
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'sometimes|integer',
            'item_id' => 'required|exists:items,id',
            'item_selling_option_id' => 'nullable|integer',
            'quantity' => 'nullable|integer|min:1',
            'status' => 'nullable|string|max:50',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        if ($response = $this->rejectUserIdMismatch($request, $request->input('user_id'))) {
            return $response;
        }

        $userId = $this->authUserId($request);

        return \Illuminate\Support\Facades\DB::transaction(function () use ($request, $userId) {
            $item = Item::with('shop.agrivet:id,status')->lockForUpdate()->find($request->item_id);
            if (! $item || ! $item->shopAgrivetIsActive()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Item not found'
                ], 404);
            }

            $option = \App\Services\ListingSellingOptions::resolve($item, $request->item_selling_option_id);
            $priced = \App\Services\ListingSellingOptions::pricedItem($item, $option);
            $existingCart = Cart::where('user_id', $userId)
                ->where('item_id', $request->item_id)
                ->where('item_selling_option_id', $option?->id)
                ->where('status', 'active')
                ->first();

            if ($option && (($existingCart?->quantity ?? 0) + ($request->quantity ?? 1))
                > \App\Services\ListingSellingOptions::available($item, $option)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['quantity' => 'Insufficient stock for this option.']);
            }

            if ($existingCart) {
                $existingCart->quantity += $request->quantity ?? 1;
                $existingCart->price_snapshot = $priced->getEffectivePrice();
                $existingCart->save();

                $existingCart->load($this->cartWith());
                return response()->json([
                    'success' => true,
                    'message' => 'Cart item quantity updated successfully',
                    'data' => $this->formatCart($existingCart)
                ]);
            }

            $cart = Cart::create([
                'user_id' => $userId,
                'item_id' => $request->item_id,
                'quantity' => $request->quantity ?? 1,
                'item_selling_option_id' => $option?->id,
                'price_snapshot' => $priced->getEffectivePrice(),
                'status' => $request->status ?? 'active',
                'created_at' => now(),
            ]);

            $cart->load($this->cartWith());
            return response()->json([
                'success' => true,
                'message' => 'Item added to cart successfully',
                'data' => $this->formatCart($cart)
            ], 201);
        });
    }

    public function update(Request $request, $id)
    {
        $cart = Cart::find($id);

        if (!$cart) {
            return response()->json([
                'success' => false,
                'message' => 'Cart item not found'
            ], 404);
        }

        if ($response = $this->ensureResourceOwner($request, $cart->user_id)) {
            return $response;
        }

        $validator = Validator::make($request->all(), [
            'quantity' => 'sometimes|integer|min:1',
            'status' => 'sometimes|string|max:50',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        if ($request->has('quantity')) {
            $item = Item::find($cart->item_id);
            if ($item) {
                $option = \App\Services\ListingSellingOptions::resolve($item, $cart->item_selling_option_id);
                if ($option && (! $cart->item_selling_option_id
                    || $request->quantity > \App\Services\ListingSellingOptions::available($item, $option))) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['quantity' => 'Select an available option with sufficient stock.']);
                }
                $cart->price_snapshot = \App\Services\ListingSellingOptions::pricedItem($item, $option)->getEffectivePrice();
            }
        }

        $cart->update($request->only(['quantity', 'status']));

        $cart->load($this->cartWith());
        return response()->json([
            'success' => true,
            'message' => 'Cart item updated successfully',
            'data' => $this->formatCart($cart)
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $cart = Cart::find($id);

        if (!$cart) {
            return response()->json([
                'success' => false,
                'message' => 'Cart item not found'
            ], 404);
        }

        if ($response = $this->ensureResourceOwner($request, $cart->user_id)) {
            return $response;
        }

        $cart->status = 'removed';
        $cart->save();

        return response()->json([
            'success' => true,
            'message' => 'Item removed from cart successfully'
        ]);
    }

    public function clear(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'sometimes|integer',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        if ($response = $this->rejectUserIdMismatch($request, $request->input('user_id'))) {
            return $response;
        }

        $deleted = Cart::where('user_id', $this->authUserId($request))
            ->where('status', 'active')
            ->update(['status' => 'removed']);

        return response()->json([
            'success' => true,
            'message' => 'Cart cleared successfully',
            'items_removed' => $deleted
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
