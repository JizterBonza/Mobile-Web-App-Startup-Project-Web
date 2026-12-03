<?php

namespace Tests\Feature;

use App\Events\NotificationsChanged;
use App\Events\OrdersChanged;
use App\Events\RiderOrdersChanged;
use App\Events\ShopConversationRead;
use App\Events\ShopMessageSent;
use App\Models\FarmOrder;
use App\Models\Notification;
use App\Models\ShopConversation;
use App\Models\ShopConversationMessage;
use App\Models\User;
use App\Services\OrderRealtimeService;
use App\Services\ShopMessagingService;
use App\Support\BroadcastChannelAccess;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReverbIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'broadcasting.default' => 'null']);
        DB::purge('sqlite');

        Schema::create('user_details', function (Blueprint $table) {
            $table->id();
            foreach (['first_name', 'last_name', 'email', 'profile_image_url', 'avatar'] as $column) {
                $table->string($column)->nullable();
            }
        });
        DB::table('user_details')->insert(['id' => 1, 'first_name' => 'Test', 'email' => 'test@example.invalid']);
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('user_type');
            $table->string('status')->default('active');
            $table->unsignedBigInteger('user_detail_id')->nullable();
            foreach (['user_credential_id', 'agrivet_id', 'farm_id', 'shipping_partner_id'] as $column) {
                $table->unsignedBigInteger($column)->nullable();
            }
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('agrivets', function (Blueprint $table) {
            $table->id();
            $table->string('status');
        });
        DB::table('agrivets')->insert([['id' => 1, 'status' => 'active'], ['id' => 2, 'status' => 'active']]);
        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('agrivet_id')->nullable();
        });
        DB::table('shops')->insert([['id' => 1, 'agrivet_id' => 1], ['id' => 2, 'agrivet_id' => 2], ['id' => 3, 'agrivet_id' => null]]);
        Schema::create('farms', fn (Blueprint $table) => $table->id());
        DB::table('farms')->insert(['id' => 1]);
        Schema::create('agrivet_vendor', function (Blueprint $table) {
            $table->unsignedBigInteger('agrivet_id');
            $table->unsignedBigInteger('vendor_id');
            $table->unsignedBigInteger('shop_id');
            $table->string('status')->default('active');
            $table->timestamps();
        });
        Schema::create('shop_conversations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shop_id')->nullable();
            $table->unsignedBigInteger('farm_id')->nullable();
            $table->unsignedBigInteger('customer_user_id');
            $table->timestamp('last_message_at')->nullable();
            $table->text('last_message_preview')->nullable();
            $table->timestamps();
        });
        Schema::create('shop_conversation_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shop_conversation_id');
            $table->unsignedBigInteger('sender_user_id');
            $table->string('sender_role');
            $table->string('type');
            $table->text('body')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
        Schema::create('shop_conversation_attachments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shop_conversation_message_id');
        });
        Schema::create('shop_conversation_reads', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shop_conversation_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamp('last_read_at');
            $table->timestamps();
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            foreach (['type', 'category', 'title', 'message', 'reference_type', 'action_url'] as $column) {
                $table->text($column)->nullable();
            }
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->json('data')->nullable();
            $table->boolean('read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
        Schema::create('refresh_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('personal_access_token_id')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    private function user(string $role = User::TYPE_CUSTOMER, array $attributes = []): User
    {
        return User::create(array_merge(['user_type' => $role, 'status' => 'active', 'user_detail_id' => 1], $attributes));
    }

    private function enableAuthorization(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb' => [
            'driver' => 'reverb', 'key' => 'test-key', 'secret' => 'test-secret', 'app_id' => 'test-id',
            'options' => ['host' => '127.0.0.1', 'port' => 9, 'scheme' => 'http', 'useTLS' => false],
        ]]);
        Broadcast::purge('reverb');
        require base_path('routes/channels.php');
    }

    private function authBody(User $user): array
    {
        return ['socket_id' => '123.456', 'channel_name' => 'private-App.Models.User.'.$user->id];
    }

    public function test_channel_access_matches_customer_vendor_owner_and_farm_boundaries(): void
    {
        $customer = $this->user();
        $other = $this->user();
        $vendor = $this->user(User::TYPE_VENDOR);
        $owner = $this->user(User::TYPE_OWNER_MANAGER, ['agrivet_id' => 1]);
        $farmOwner = $this->user(User::TYPE_OWNER_MANAGER, ['farm_id' => 1]);
        DB::table('agrivet_vendor')->insert(['agrivet_id' => 1, 'shop_id' => 1, 'vendor_id' => $vendor->id]);
        $chat = ShopConversation::create(['shop_id' => 1, 'customer_user_id' => $customer->id]);
        $farmChat = ShopConversation::create(['farm_id' => 1, 'customer_user_id' => $customer->id]);
        $access = app(BroadcastChannelAccess::class);
        foreach ([$customer, $vendor, $owner] as $allowed) {
            $this->assertTrue($access->conversation($allowed, $chat->id));
        }
        $this->assertFalse($access->conversation($other, $chat->id));
        $this->assertTrue($access->conversation($farmOwner, $farmChat->id));
        $this->assertFalse($access->conversation($owner, $farmChat->id));
        $this->assertFalse($access->shop($owner, 2));
        $this->assertFalse($access->shop($vendor, 2));
        $this->assertFalse($access->shop($farmOwner, 3));
        $orphanChat = ShopConversation::create(['shop_id' => 3, 'customer_user_id' => $customer->id]);
        $this->assertFalse($access->conversation($farmOwner, $orphanChat->id));
        $this->assertFalse($access->farm($farmOwner, 2));
        $this->assertFalse($access->user($other, $customer->id));
        foreach (['0', '-1', '01', '1abc', '999999999999999999999999', null] as $invalid) {
            $this->assertFalse($access->conversation($customer, $invalid));
        }
        $customer->status = 'inactive';
        $this->assertFalse($access->user($customer, $customer->id));
    }

    public function test_web_and_bearer_auth_sign_only_authorized_private_channels(): void
    {
        $user = $this->user();
        $this->enableAuthorization();
        $this->postJson('/broadcasting/auth', $this->authBody($user))->assertUnauthorized();
        $this->postJson('/api/broadcasting/auth', $this->authBody($user))->assertUnauthorized();
        $this->actingAs($user)->postJson('/broadcasting/auth', $this->authBody($user))->assertOk()->assertJsonStructure(['auth']);
        $this->postJson('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-App.Models.User.999'])->assertForbidden();
        $this->postJson('/broadcasting/auth', ['socket_id' => 'bad', 'channel_name' => 'test-channel'])->assertUnprocessable();
        auth()->forgetGuards();
        $token = $user->createToken('reverb-test', ['*'], now()->addHour())->plainTextToken;
        $this->withToken($token)->postJson('/api/broadcasting/auth', $this->authBody($user))->assertOk()->assertJsonStructure(['auth']);
    }

    public function test_dashboard_order_channels_require_the_correct_role_and_agrivet(): void
    {
        $this->enableAuthorization();
        $owner = $this->user(User::TYPE_OWNER_MANAGER, ['agrivet_id' => 1]);
        $admin = $this->user(User::TYPE_ADMIN);
        $partner = $this->user(User::TYPE_SHIPPING_PARTNER);
        $body = ['socket_id' => '123.456'];

        foreach ([
            [$owner, 'agrivet-orders.1', 200],
            [$owner, 'agrivet-orders.2', 403],
            [$admin, 'logistics-orders', 200],
            [$partner, 'shipping-orders', 200],
            [$partner, 'logistics-orders', 403],
            [$admin, 'shipping-orders', 403],
        ] as [$user, $channel, $status]) {
            $this->actingAs($user)->postJson('/broadcasting/auth', [
                ...$body, 'channel_name' => 'private-'.$channel,
            ])->assertStatus($status);
        }
    }

    public function test_rider_orders_channel_requires_an_active_rider(): void
    {
        $this->enableAuthorization();
        $body = ['socket_id' => '123.456', 'channel_name' => 'private-rider-orders'];
        $this->postJson('/api/broadcasting/auth', $body)->assertUnauthorized();

        foreach ([$this->user(), $this->user(User::TYPE_ADMIN), $this->user(User::TYPE_RIDER, ['status' => 'inactive'])] as $user) {
            auth()->forgetGuards();
            $token = $user->createToken('rider-channel-test')->plainTextToken;
            $this->withToken($token)->postJson('/api/broadcasting/auth', $body)->assertForbidden();
        }

        auth()->forgetGuards();
        $rider = $this->user(User::TYPE_RIDER);
        $token = $rider->createToken('rider-channel-test')->plainTextToken;
        $this->withToken($token)->postJson('/api/broadcasting/auth', $body)->assertOk()->assertJsonStructure(['auth']);
        $this->postJson('/api/broadcasting/auth', [...$body, 'channel_name' => 'private-rider-orders.1'])->assertUnprocessable();

        $event = new RiderOrdersChanged;
        $this->assertSame('rider.orders.changed', $event->broadcastAs());
        $this->assertSame('private-rider-orders', $event->broadcastOn()[0]->name);
        $this->assertSame([], $event->broadcastWith());
    }

    public function test_web_auth_enforces_custom_expiry_and_inactivity(): void
    {
        $user = $this->user();
        $this->enableAuthorization();
        $this->actingAs($user)->withSession(['session_timeout' => now()->subMinute()])
            ->postJson('/broadcasting/auth', $this->authBody($user))->assertUnauthorized();
        $this->actingAs($user)->withSession(['session_timeout' => now()->addHour(), 'last_activity' => now()->subHours(3)])
            ->postJson('/broadcasting/auth', $this->authBody($user))->assertUnauthorized();
    }

    public function test_web_auth_requires_csrf_outside_the_test_bypass(): void
    {
        $user = $this->user();
        $this->enableAuthorization();
        // Laravel normally skips CSRF in tests; exercise the production middleware path.
        $this->app->instance('env', 'local');
        $this->actingAs($user)->postJson('/broadcasting/auth', $this->authBody($user))->assertStatus(419);
        $this->withSession(['_token' => 'csrf-test-token'])->withHeader('X-CSRF-TOKEN', 'csrf-test-token')
            ->postJson('/broadcasting/auth', $this->authBody($user))->assertOk();
    }

    public function test_api_auth_rejects_expired_revoked_and_inactive_accounts(): void
    {
        $user = $this->user();
        $this->enableAuthorization();
        $expired = $user->createToken('expired', ['*'], now()->subMinute())->plainTextToken;
        $this->withToken($expired)->postJson('/api/broadcasting/auth', $this->authBody($user))->assertUnauthorized();
        auth()->forgetGuards();
        $revoked = $user->createToken('revoked')->plainTextToken;
        $user->tokens()->delete();
        $this->withToken($revoked)->postJson('/api/broadcasting/auth', $this->authBody($user))->assertUnauthorized();
        auth()->forgetGuards();
        $token = $user->createToken('inactive')->plainTextToken;
        DB::table('users')->where('id', $user->id)->update(['status' => 'inactive']);
        $this->withToken($token)->postJson('/api/broadcasting/auth', $this->authBody($user))->assertForbidden()->assertJsonPath('code', 'account_inactive');
    }

    public function test_farm_order_claim_refreshes_the_customer_farm_and_shipping_queues_after_commit(): void
    {
        Event::fake([OrdersChanged::class]);

        $order = new FarmOrder([
            'farm_id' => 1,
            'customer_id' => 2,
            'status' => 'prepared',
            'fulfillment_method' => 'delivery',
            'deposit_paid_at' => now(),
        ]);
        $order->syncOriginal();
        $order->fill(['shipping_partner_id' => 3, 'status' => 'for_pickup']);

        DB::beginTransaction();
        app(OrderRealtimeService::class)->farmOrder($order);
        Event::assertNotDispatched(OrdersChanged::class);
        DB::commit();

        Event::assertDispatched(OrdersChanged::class, fn (OrdersChanged $event) =>
            $event->broadcastWith() === [] && array_map(
                fn ($channel) => $channel->name,
                $event->broadcastOn(),
            ) === ['private-farm.1', 'private-App.Models.User.2', 'private-App.Models.User.3', 'private-shipping-orders']
        );
    }

    public function test_notification_observer_waits_for_outer_commit_and_suppresses_rollback(): void
    {
        Event::fake([NotificationsChanged::class]);
        DB::beginTransaction();
        DB::transaction(fn () => Notification::createForUser(1, 'system', 'Private title', 'Private body'));
        Event::assertNotDispatched(NotificationsChanged::class);
        DB::commit();
        Event::assertDispatchedTimes(NotificationsChanged::class, 1);
        DB::beginTransaction();
        Notification::createForUser(1, 'system', 'Rollback', 'Rollback');
        DB::rollBack();
        Event::assertDispatchedTimes(NotificationsChanged::class, 1);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_notification_single_and_bulk_changes_keep_existing_responses(): void
    {
        Event::fake([NotificationsChanged::class]);
        $user = $this->user();
        $other = $this->user();
        $notification = Notification::createForUser($user->id, 'system', 'Title', 'Body');
        $this->actingAs($user, 'sanctum')->postJson('/api/notifications/'.$notification->id.'/read')->assertOk();
        $this->postJson('/api/notifications/read-all')->assertOk();
        $this->deleteJson('/api/notifications/clear-read')->assertOk();
        Event::assertDispatched(NotificationsChanged::class, fn ($event) => $event->change === 'updated');
        Event::assertDispatched(NotificationsChanged::class, fn ($event) => $event->change === 'bulk_read');
        Event::assertDispatched(NotificationsChanged::class, fn ($event) => $event->change === 'clear_read');
        $foreign = Notification::createForUser($other->id, 'system', 'Other', 'Other');
        $this->postJson('/api/notifications/'.$foreign->id.'/read')->assertNotFound();
        $this->deleteJson('/api/notifications/'.$foreign->id)->assertNotFound();
        $own = Notification::createForUser($user->id, 'system', 'Own', 'Own');
        $this->deleteJson('/api/notifications/'.$own->id)->assertOk();
        Event::assertDispatched(NotificationsChanged::class, fn ($event) => $event->change === 'deleted' && $event->notificationId === $own->id);
    }

    public function test_failed_transport_does_not_undo_persisted_notifications(): void
    {
        Event::listen(NotificationsChanged::class, fn () => throw new \RuntimeException('simulated transport failure'));
        DB::transaction(fn () => Notification::createForUser(1, 'system', 'Still saved', 'Body'));
        $this->assertDatabaseHas('notifications', ['title' => 'Still saved']);
    }

    public function test_messaging_service_broadcasts_only_after_commit(): void
    {
        Event::fake([ShopMessageSent::class, ShopConversationRead::class]);
        $customer = $this->user();
        $conversation = ShopConversation::create(['shop_id' => 1, 'customer_user_id' => $customer->id]);
        DB::beginTransaction();
        $message = app(ShopMessagingService::class)->sendMessage($conversation, $customer, 'Hello');
        Event::assertNotDispatched(ShopMessageSent::class);
        Event::assertNotDispatched(ShopConversationRead::class);
        DB::commit();
        Event::assertDispatched(ShopMessageSent::class, fn ($event) => $event->payload['message']['id'] === $message->id);
        Event::assertDispatched(ShopConversationRead::class);
        DB::beginTransaction();
        app(ShopMessagingService::class)->sendMessage($conversation->fresh(), $customer, 'Rollback');
        DB::rollBack();
        Event::assertDispatchedTimes(ShopMessageSent::class, 1);
        $this->assertDatabaseCount('shop_conversation_messages', 1);
    }

    public function test_events_keep_explicit_payloads_and_private_destinations(): void
    {
        $conversation = (new ShopConversation)->forceFill(['id' => 10, 'shop_id' => 2, 'farm_id' => null]);
        $chat = new ShopMessageSent($conversation, new ShopConversationMessage, ['conversation_id' => 10, 'message' => ['id' => 4]], [7, 7, 8]);
        $this->assertSame(['private-shop-conversation.10', 'private-App.Models.User.7', 'private-App.Models.User.8', 'private-shop.2'], array_map(fn ($channel) => $channel->name, $chat->broadcastOn()));
        $this->assertSame(['conversation_id', 'message'], array_keys($chat->broadcastWith()));
        $notification = new NotificationsChanged(7, 'created', 9);
        $this->assertSame('private-App.Models.User.7', $notification->broadcastOn()[0]->name);
        $this->assertSame(['user_id', 'notification_id', 'change', 'occurred_at'], array_keys($notification->broadcastWith()));
        $this->assertSame('notifications.changed', $notification->broadcastAs());
        $this->assertSame('shop.message.sent', $chat->broadcastAs());
    }

    public function test_transport_failure_preserves_chat_message_and_read_cursor(): void
    {
        Event::listen(ShopMessageSent::class, fn () => throw new \RuntimeException('simulated transport failure'));
        $customer = $this->user();
        $conversation = ShopConversation::create(['shop_id' => 1, 'customer_user_id' => $customer->id]);
        $message = app(ShopMessagingService::class)->sendMessage($conversation, $customer, 'Saved despite outage');
        $this->assertDatabaseHas('shop_conversation_messages', ['id' => $message->id, 'body' => 'Saved despite outage']);
        $this->assertDatabaseHas('shop_conversation_reads', ['shop_conversation_id' => $conversation->id, 'user_id' => $customer->id]);
    }

    public function test_shared_notification_header_is_scoped_to_the_current_user(): void
    {
        $user = $this->user();
        $other = $this->user();
        Notification::createForUser($user->id, 'system', 'Mine', 'Mine');
        Notification::createForUser($other->id, 'system', 'Other user', 'Private');
        \Illuminate\Support\Facades\Route::middleware('web')->get('/_reverb_test/props', fn () => \Inertia\Inertia::render('Dashboard/Settings'));
        $this->actingAs($user)->get('/_reverb_test/props')
            ->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->where('headerNotifications.unread_count', 1)
            ->where('headerNotifications.items.0.title', 'Mine'));
    }

    public function test_there_is_exactly_one_post_auth_route_per_client_type(): void
    {
        foreach (['broadcasting/auth', 'api/broadcasting/auth'] as $uri) {
            $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($route) => $route->uri() === $uri);
            $this->assertCount(1, $routes);
            $this->assertSame(['POST'], $routes->first()->methods());
        }
    }
}
