<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Shop extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'shops';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $hidden = ['permit_url', 'bank_name', 'account_name', 'account_number'];

    protected $fillable = [
        'agrivet_id',
        'zone_id',
        'shop_name',
        'shop_description',
        'shop_address',
        'shop_city',
        'shop_postal_code',
        'shop_province',
        'shop_lat',
        'shop_long',
        'contact_number',
        'average_rating',
        'total_reviews',
        'shop_status',
        'logo_url',
        'permit_url',
        'operating_days',
        'operating_hours',
        'half_day_schedule',
        'bank_name',
        'account_name',
        'account_number',
        'wallet_balance',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'shop_lat' => 'decimal:7',
            'shop_long' => 'decimal:7',
            'average_rating' => 'decimal:2',
            'total_reviews' => 'integer',
            'wallet_balance' => 'decimal:2',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /**
     * Get the agrivet that owns the shop.
     */
    public function agrivet()
    {
        return $this->belongsTo(Agrivet::class);
    }

    /**
     * Shops with no Agrivet stay visible. Shops under an inactive Agrivet do not.
     */
    public function scopeWhereAgrivetIsActive($query)
    {
        return $query->where(function ($query) {
            $query->whereNull('agrivet_id')
                ->orWhereHas('agrivet', function ($agrivet) {
                    $agrivet->whereRaw('LOWER(TRIM(status)) = ?', ['active']);
                });
        });
    }

    public function scopeVisibleToCustomers($query)
    {
        return $query->whereRaw('LOWER(TRIM(shop_status)) = ?', ['active'])
            ->whereAgrivetIsActive();
    }

    public function isVisibleToCustomers(): bool
    {
        // Some customer responses load only a subset of the shop columns.
        if (! array_key_exists('shop_status', $this->attributes)
            || ! array_key_exists('agrivet_id', $this->attributes)) {
            return $this->newQuery()->whereKey($this->getKey())->visibleToCustomers()->exists();
        }

        return strtolower(trim((string) $this->shop_status)) === 'active'
            && $this->agrivetIsActive();
    }

    public function agrivetIsActive(): bool
    {
        if (! $this->agrivet_id) {
            return true;
        }

        if ($this->relationLoaded('agrivet')) {
            if (! $this->agrivet) {
                return false;
            }

            if (array_key_exists('status', $this->agrivet->getAttributes())) {
                return $this->agrivet->isActive();
            }
        }

        return Agrivet::query()
            ->whereKey($this->agrivet_id)
            ->whereRaw('LOWER(TRIM(status)) = ?', ['active'])
            ->exists();
    }

    /**
     * When true, JSON uses the Agrivet logo as the profile picture
     * and this shop's storefront photo as the cover (banner_url).
     */
    protected bool $presentStoreProfile = false;

    /**
     * Storefront photo stored on the shop. This is the cover image.
     */
    public function storefrontPath(): ?string
    {
        $path = $this->attributes['logo_url'] ?? null;

        return is_string($path) && trim($path) !== '' ? $path : null;
    }

    /**
     * Agrivet logo, shared by every store under that Agrivet.
     */
    public function agrivetLogoPath(): ?string
    {
        $this->ensureAgrivetLogoLoaded();

        $path = $this->agrivet?->logo_url;

        return is_string($path) && trim($path) !== '' ? $path : null;
    }

    /**
     * Cover path. Not a shops column; exposed when appended for API payloads.
     */
    public function getBannerUrlAttribute(): ?string
    {
        return $this->storefrontPath();
    }

    /**
     * Profile picture is the Agrivet logo. Cover is this store's storefront.
     * The shops.logo_url column itself stays the storefront photo.
     */
    public function includeAgrivetBanner(): static
    {
        $this->ensureAgrivetLogoLoaded();
        $this->append('banner_url');
        $this->makeHidden('agrivet');
        $this->presentStoreProfile = true;

        return $this;
    }

    public function toArray(): array
    {
        $array = parent::toArray();

        if ($this->presentStoreProfile) {
            $array['logo_url'] = $this->agrivetLogoPath();
            $array['banner_url'] = $this->storefrontPath();
        }

        return $array;
    }

    private function ensureAgrivetLogoLoaded(): void
    {
        if (! $this->agrivet_id) {
            return;
        }

        $agrivet = $this->relationLoaded('agrivet') ? $this->agrivet : null;

        if ($agrivet && array_key_exists('logo_url', $agrivet->getAttributes())) {
            return;
        }

        $this->load(['agrivet' => function ($query) {
            $query->select('id', 'logo_url', 'status');
        }]);
    }

    /**
     * Get the zone where this shop is located.
     */
    public function zone()
    {
        return $this->belongsTo(Zone::class);
    }

    /**
     * Get the vendors associated with this shop through agrivet_vendor pivot.
     */
    public function vendors()
    {
        return $this->belongsToMany(User::class, 'agrivet_vendor', 'shop_id', 'vendor_id')
            ->withPivot('agrivet_id', 'status')
            ->withTimestamps();
    }

    /**
     * Get the items for the shop.
     */
    public function items()
    {
        return $this->hasMany(Item::class);
    }

    /**
     * Get the reviews for the shop.
     */
    public function ratingReviews()
    {
        return $this->hasMany(RatingReview::class);
    }

    /**
     * Customer conversations for this shop.
     */
    public function conversations()
    {
        return $this->hasMany(ShopConversation::class);
    }

    public function payouts()
    {
        return $this->hasMany(Payout::class);
    }

    public function walletTransactions()
    {
        return $this->hasMany(ShopWalletTransaction::class);
    }
}

