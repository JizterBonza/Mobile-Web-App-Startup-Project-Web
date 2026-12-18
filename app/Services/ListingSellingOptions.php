<?php

namespace App\Services;

use App\Models\Item;
use App\Models\ItemSellingOption;
use App\Models\ProductCatalogSellingOption;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ListingSellingOptions
{
    public static function configure(Item $item, Request $request): void
    {
        if (! $request->has('stock_method')) {
            return;
        }

        $data = $request->validate([
            'stock_method' => 'required|in:shared,separate',
            'shared_stock_quantity' => 'required_if:stock_method,shared|nullable|numeric|min:0|max:99999999999',
            'shared_reorder_level' => 'nullable|numeric|min:0|max:99999999999',
            'listing_options' => 'required|array|min:1|max:100',
            'listing_options.*.catalog_option_id' => 'required|integer|distinct',
            'listing_options.*.price' => 'required|numeric|min:0|max:9999999999.99',
            'listing_options.*.stock_quantity' => 'required_if:stock_method,separate|nullable|integer|min:0|max:2147483647',
            'listing_options.*.reorder_level' => 'nullable|integer|min:0|max:2147483647',
        ]);

        $catalog = ProductCatalogSellingOption::where('product_catalog_id', $item->product_catalog_id)
            ->where('is_active', true)
            ->whereIn('id', array_column($data['listing_options'], 'catalog_option_id'))
            ->get()->keyBy('id');
        if (! $item->product_catalog_id || $catalog->count() !== count($data['listing_options'])) {
            throw ValidationException::withMessages(['listing_options' => 'Choose approved options for this product.']);
        }

        $shared = $data['stock_method'] === 'shared';
        $current = ItemSellingOption::where('item_id', $item->id)->get()->keyBy('product_catalog_selling_option_id');
        if (! \App\Models\ProductCatalog::approved()->whereKey($item->product_catalog_id)->exists()) {
            $increasing = $shared
                ? (float) $data['shared_stock_quantity'] > (float) $item->shared_stock_quantity
                : collect($data['listing_options'])->contains(fn (array $row) =>
                    (int) $row['stock_quantity'] > (int) $current->get($row['catalog_option_id'])?->stock_quantity
                );
            if ($increasing) {
                throw ValidationException::withMessages(['listing_options' => 'Stock cannot be increased for an unavailable catalog product.']);
            }
        }
        if ($shared && $catalog->pluck('amount_unit')->unique()->count() !== 1) {
            throw ValidationException::withMessages(['listing_options' => 'Shared stock requires the same amount unit for every option.']);
        }

        if ($item->stock_method && (
            $item->stock_method !== $data['stock_method']
            || ($shared && $item->shared_stock_unit !== $catalog->first()->amount_unit)
        )) {
            if (\App\Models\OrderItem::where('item_id', $item->id)->whereNotNull('stock_method_at_purchase')->exists()) {
                throw ValidationException::withMessages([
                    'stock_method' => 'The stock method and unit are fixed once the listing has selling-option orders.',
                ]);
            }
        }

        $item->stock_method = $data['stock_method'];
        $item->shared_stock_quantity = $shared ? $data['shared_stock_quantity'] : null;
        $item->shared_reorder_level = $shared ? ($data['shared_reorder_level'] ?? null) : null;
        $item->shared_stock_unit = $shared ? $catalog->first()->amount_unit : null;
        $item->save();

        ItemSellingOption::where('item_id', $item->id)
            ->whereNotIn('product_catalog_selling_option_id', $catalog->keys())->update(['is_enabled' => false]);

        foreach ($data['listing_options'] as $row) {
            ItemSellingOption::updateOrCreate([
                'item_id' => $item->id,
                'product_catalog_selling_option_id' => $row['catalog_option_id'],
            ], [
                'price' => $row['price'],
                'is_enabled' => true,
                'stock_quantity' => $shared ? null : $row['stock_quantity'],
                'reorder_level' => $shared ? null : ($row['reorder_level'] ?? null),
            ]);
        }

        self::refreshListingSummary($item);
    }

    public static function refreshListingSummary(Item $item): void
    {
        $options = ItemSellingOption::where('item_id', $item->id)
            ->where('is_enabled', true)
            ->whereHas('catalogOption', fn ($query) => $query->where('is_active', true))
            ->with('catalogOption')->get();
        $available = $options->map(fn (ItemSellingOption $option) => self::available($item, $option));
        $item->item_quantity = min(2147483647, $available->max() ?? 0);
        if ($options->isNotEmpty()) {
            $item->item_price = $options->min('price');
        }
        $item->save();
    }

    public static function resolve(Item $item, mixed $id, bool $lock = false): ?ItemSellingOption
    {
        if (! $item->stock_method && ! $id) {
            return null;
        }

        $query = ItemSellingOption::where('item_id', $item->id)
            ->where('is_enabled', true)
            ->whereHas('catalogOption', fn ($query) => $query->where('is_active', true))
            ->with('catalogOption');

        if ($id) {
            $query->whereKey($id);
        }

        if ($lock) {
            $query->lockForUpdate();
        }

        $options = $query->limit(2)->get();
        if ($lock && $options->count() === 1) {
            $catalog = ProductCatalogSellingOption::whereKey($options->first()->product_catalog_selling_option_id)
                ->where('is_active', true)->lockForUpdate()->first();
            $options = $catalog ? $options : $options->take(0);
            if ($catalog) {
                $options->first()->setRelation('catalogOption', $catalog);
            }
        }
        if ($options->count() !== 1) {
            throw ValidationException::withMessages([
                'item_selling_option_id' => 'Select an available selling option for this product.',
            ]);
        }

        return $options->first();
    }

    public static function pricedItem(Item $item, ?ItemSellingOption $option): Item
    {
        if (! $option) {
            return $item;
        }

        $priced = clone $item;
        $priced->item_price = $option->price;

        return $priced;
    }

    public static function forCustomer(Item $item): array
    {
        if (! $item->stock_method) {
            return [];
        }

        return ItemSellingOption::where('item_id', $item->id)
            ->where('is_enabled', true)
            ->whereHas('catalogOption', fn ($query) => $query->where('is_active', true))
            ->with('catalogOption')->get()->map(function (ItemSellingOption $option) use ($item) {
                $priced = self::pricedItem($item, $option);

                return [
                    'id' => $option->id,
                    'label' => $option->catalogOption->label,
                    'effective_price' => $priced->getEffectivePrice(),
                    'list_price' => $priced->getListPrice(),
                    'available_quantity' => self::available($item, $option),
                    'delivery_weight_kg' => $option->catalogOption->delivery_weight_kg,
                ];
            })->all();
    }

    public static function restoreForCancellation(int $orderId, int $shopId): void
    {
        $lines = \App\Models\OrderItem::where('order_id', $orderId)->where('shop_id', $shopId)
            ->whereNotNull('stock_method_at_purchase')->whereNull('option_stock_restored_at')
            ->orderBy('item_id')->lockForUpdate()->get();
        foreach ($lines as $line) {
            $item = Item::whereKey($line->item_id)->lockForUpdate()->first();
            if (! $item) {
                continue;
            }
            if ($line->stock_method_at_purchase === 'shared') {
                $item->increment('shared_stock_quantity', (float) $line->amount_per_purchase_snapshot * $line->quantity);
            } elseif ($line->item_selling_option_id) {
                ItemSellingOption::whereKey($line->item_selling_option_id)
                    ->increment('stock_quantity', $line->quantity);
            }
            $item->decrement('sold_count', min((int) $item->sold_count, (int) $line->quantity));
            self::refreshListingSummary($item);
            $line->forceFill(['option_stock_restored_at' => now()])->save();
        }
    }

    public static function available(Item $item, ItemSellingOption $option): int
    {
        if ($item->stock_method === 'separate') {
            return (int) $option->stock_quantity;
        }

        if ($item->shared_stock_unit !== $option->catalogOption->amount_unit) {
            return 0;
        }

        $stock = (int) round((float) $item->shared_stock_quantity * 10000);
        $pack = (int) round((float) $option->catalogOption->amount_per_purchase * 10000);

        return intdiv($stock, $pack);
    }
}
