<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\MobileCheckoutSetting;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MobileMaintenanceTest extends TestCase
{
    private const URL = '/dashboard/super-admin/mobile-maintenance';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('user_type');
            $table->string('status');
            $table->timestamps();
        });
        (require database_path('migrations/2025_12_16_122348_create_notifications_table.php'))->up();
        (require database_path('migrations/2026_02_11_000000_create_activity_logs_table.php'))->up();
        (require database_path('migrations/2026_12_04_000001_create_mobile_checkout_settings_table.php'))->up();
    }

    public function test_super_admin_can_pause_and_resume_with_one_audit_entry_per_change(): void
    {
        $superAdmin = User::create(['user_type' => User::TYPE_SUPER_ADMIN, 'status' => User::STATUS_ACTIVE]);
        $this->actingAs($superAdmin)->get(self::URL)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard/MobileMaintenance')->where('maintenanceEnabled', false));

        $this->patch(self::URL, ['maintenance_enabled' => 'invalid'])->assertSessionHasErrors('maintenance_enabled');
        $this->patch(self::URL, ['maintenance_enabled' => true])->assertRedirect(self::URL);
        $this->patch(self::URL, ['maintenance_enabled' => true])->assertRedirect(self::URL);
        $this->get(self::URL)->assertOk()->assertInertia(fn (Assert $page) => $page->where('maintenanceEnabled', true));
        $this->assertDatabaseCount('activity_logs', 1);

        $this->patch(self::URL, ['maintenance_enabled' => false])->assertRedirect(self::URL);
        $this->get(self::URL)->assertOk()->assertInertia(fn (Assert $page) => $page->where('maintenanceEnabled', false));

        $logs = ActivityLog::orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertEquals([$superAdmin->id, $superAdmin->id], $logs->pluck('user_id')->all());
        $this->assertSame([['maintenance_enabled' => false], ['maintenance_enabled' => true]], $logs->pluck('old_values')->all());
        $this->assertSame([['maintenance_enabled' => true], ['maintenance_enabled' => false]], $logs->pluck('new_values')->all());
    }

    public function test_guest_and_regular_admin_cannot_access_or_change_maintenance(): void
    {
        $this->get(self::URL)->assertRedirect('/login');
        $this->patch(self::URL, ['maintenance_enabled' => true])->assertRedirect('/login');

        $admin = User::create(['user_type' => User::TYPE_ADMIN, 'status' => User::STATUS_ACTIVE]);
        $this->actingAs($admin)->get(self::URL)->assertRedirect($admin->getDashboardUrl());
        $this->patch(self::URL, ['maintenance_enabled' => true])->assertRedirect($admin->getDashboardUrl());

        $this->assertDatabaseHas('mobile_checkout_settings', ['id' => MobileCheckoutSetting::ID, 'maintenance_enabled' => false]);
        $this->assertDatabaseCount('activity_logs', 0);
    }
}
