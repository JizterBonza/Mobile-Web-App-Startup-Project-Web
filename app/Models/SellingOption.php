<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SellingOption extends Model
{
    protected $fillable = ['label', 'amount_per_purchase', 'amount_unit', 'delivery_weight_kg', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function catalogOptions(): HasMany
    {
        return $this->hasMany(ProductCatalogSellingOption::class);
    }
}
