<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductCatalogSellingOption extends Model
{
    protected $fillable = [
        'product_catalog_id', 'selling_option_id', 'label', 'amount_per_purchase',
        'amount_unit', 'delivery_weight_kg', 'is_active',
    ];

    protected $casts = ['is_active' => 'boolean'];
}
