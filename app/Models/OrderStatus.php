<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrderStatus extends Model
{
    use HasFactory;

    public const READY_FOR_DELIVERY = 'Ready for Delivery';

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'order_status';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'stat_description',
        'is_active',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function isReadyForDelivery(): bool
    {
        return $this->is_active && strcasecmp($this->stat_description, self::READY_FOR_DELIVERY) === 0;
    }

    /**
     * Get the order_shops with this status.
     */
    public function orderShops()
    {
        return $this->hasMany(OrderShop::class, 'order_status', 'id');
    }
}














