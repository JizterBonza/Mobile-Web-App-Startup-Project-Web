<?php

use App\Events\RiderOrdersChanged;
use App\Models\User;
use App\Support\BroadcastChannelAccess;
use Illuminate\Support\Facades\Broadcast;

// Loaded by AppServiceProvider, including when HTTP routes are cached.
Broadcast::channel('App.Models.User.{id}', fn (User $user, $id) => app(BroadcastChannelAccess::class)->user($user, $id));

Broadcast::channel('shop-conversation.{id}', fn (User $user, $id) => app(BroadcastChannelAccess::class)->conversation($user, $id));

Broadcast::channel('farm.{id}', fn (User $user, $id) => app(BroadcastChannelAccess::class)->farm($user, $id));

Broadcast::channel('shop.{id}', fn (User $user, $id) => app(BroadcastChannelAccess::class)->shop($user, $id));

Broadcast::channel('agrivet-orders.{id}', fn (User $user, $id) => app(BroadcastChannelAccess::class)->validId($id)
    && $user->isActive() && $user->user_type === User::TYPE_OWNER_MANAGER && (int) $user->agrivet_id === (int) $id);

Broadcast::channel('logistics-orders', fn (User $user) => $user->isActive()
    && in_array($user->user_type, [User::TYPE_SUPER_ADMIN, User::TYPE_ADMIN], true));

Broadcast::channel('shipping-orders', fn (User $user) => $user->isActive() && $user->user_type === User::TYPE_SHIPPING_PARTNER);

Broadcast::channel(RiderOrdersChanged::CHANNEL, fn (User $user) => $user->user_type === User::TYPE_RIDER && $user->isActive());
