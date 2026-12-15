<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemSellingOption extends Model
{
    protected $fillable = [
        'item_id', 'product_catalog_selling_option_id', 'price', 'is_enabled',
        'stock_quantity', 'reorder_level',
    ];

    protected $casts = ['is_enabled' => 'boolean', 'price' => 'decimal:2'];

    public function catalogOption(): BelongsTo
    {
        return $this->belongsTo(ProductCatalogSellingOption::class, 'product_catalog_selling_option_id');
    }
}
