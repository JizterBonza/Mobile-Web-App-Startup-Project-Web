<?php

namespace App\Support;

use App\Models\Farm;
use App\Models\Shop;
use App\Models\ShopConversation;
use App\Models\User;

class BroadcastChannelAccess
{
    public function validId($id): bool
    {
        return is_scalar($id) && preg_match('/\A[1-9][0-9]*\z/', (string) $id) === 1
            && filter_var($id, FILTER_VALIDATE_INT) !== false;
    }

    public function user(User $user, $id): bool
    {
        return $this->validId($id) && $user->isActive() && (int) $user->id === (int) $id;
    }

    public function shop(User $user, $id): bool
    {
        if (! $this->validId($id) || ! $user->isActive()) {
            return false;
        }

        $shop = Shop::query()->find($id, ['id', 'agrivet_id']);
        if (! $shop) {
            return false;
        }

        return match ($user->user_type) {
            User::TYPE_OWNER_MANAGER => $user->agrivet_id && $shop->agrivet_id
                && (int) $user->agrivet_id === (int) $shop->agrivet_id,
            User::TYPE_VENDOR => $user->shops()->where('shops.id', $shop->id)->exists(),
            default => false,
        };
    }

    public function farm(User $user, $id): bool
    {
        return $this->validId($id) && $user->isActive()
            && $user->user_type === User::TYPE_OWNER_MANAGER && $user->farm_id
            && (int) $user->farm_id === (int) $id && Farm::query()->whereKey($id)->exists();
    }

    public function conversation(User $user, $id): bool
    {
        if (! $this->validId($id) || ! $user->isActive()) {
            return false;
        }

        $conversation = ShopConversation::query()->find($id);
        if (! $conversation) {
            return false;
        }

        if ((int) $user->id === (int) $conversation->customer_user_id) {
            return true;
        }

        return $conversation->shop_id
            ? $this->shop($user, $conversation->shop_id)
            : $this->farm($user, $conversation->farm_id);
    }
}
