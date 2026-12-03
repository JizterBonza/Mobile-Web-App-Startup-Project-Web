<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Symfony\Component\HttpFoundation\Response;

class MobileCheckoutSetting extends Model
{
    public const ID = 1;

    public $incrementing = false;

    protected function casts(): array
    {
        return ['maintenance_enabled' => 'boolean'];
    }

    public static function ensureOrderingIsOpen(): void
    {
        // Hold a shared lock until checkout commits so a pause waits for admitted orders.
        $setting = static::query()->sharedLock()->findOrFail(self::ID);

        if ($setting->maintenance_enabled) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'code' => 'CHECKOUT_MAINTENANCE',
                'message' => 'Checkout is temporarily paused for maintenance. Please try again later.',
            ], Response::HTTP_SERVICE_UNAVAILABLE));
        }
    }
}
