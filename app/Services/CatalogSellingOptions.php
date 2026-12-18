<?php

namespace App\Services;

use App\Models\ProductCatalog;
use App\Models\ProductCatalogSellingOption;
use App\Models\SellingOption;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CatalogSellingOptions
{
    public static function readInput(Request $request): ?array
    {
        if (! $request->has('selling_options')) {
            return null;
        }

        $input = $request->input('selling_options');
        if (is_string($input)) {
            $input = json_decode($input, true);
        }

        return Validator::make(['selling_options' => $input], [
            'selling_options' => 'present|array|max:100',
            'selling_options.*.selling_option_id' => 'required|integer|distinct',
            'selling_options.*.amount_per_purchase' => 'required|numeric|min:0.0001|max:99999999.9999',
            'selling_options.*.amount_unit' => 'required|string|max:50',
            'selling_options.*.delivery_weight_kg' => 'required|numeric|min:0.000001|max:999999.999999',
            'selling_options.*.is_active' => 'required|boolean',
        ])->validate()['selling_options'];
    }

    public static function sync(ProductCatalog $product, ?array $rows): void
    {
        if ($rows === null) {
            return;
        }

        $existing = ProductCatalogSellingOption::where('product_catalog_id', $product->id)
            ->get()->keyBy('selling_option_id');
        $presets = SellingOption::whereIn('id', array_column($rows, 'selling_option_id'))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        foreach ($rows as $index => $row) {
            $id = $row['selling_option_id'];
            $option = $existing->get($id);
            $preset = $presets->get($id);

            if (! $option && ! $preset?->is_active) {
                throw ValidationException::withMessages([
                    "selling_options.$index.selling_option_id" => 'Choose an active selling option.',
                ]);
            }

            $option ??= new ProductCatalogSellingOption([
                'product_catalog_id' => $product->id,
                'selling_option_id' => $id,
                'label' => $preset->label,
            ]);

            $option->fill($row)->save();
            $existing->forget($id);
        }

        foreach ($existing as $option) {
            $option->update(['is_active' => false]);
        }
    }
}
