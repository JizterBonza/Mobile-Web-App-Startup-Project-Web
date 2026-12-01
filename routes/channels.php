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

Broadcast::channel(RiderOrdersChanged::CHANNEL, fn (User $user) => $user->user_type === User::TYPE_RIDER && $user->isActive());
