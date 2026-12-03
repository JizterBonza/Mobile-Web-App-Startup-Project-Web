<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\MobileCheckoutSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class MobileMaintenanceController extends Controller
{
    public function index(): Response
    {
        $setting = MobileCheckoutSetting::query()->useWritePdo()->findOrFail(MobileCheckoutSetting::ID);

        return Inertia::render('Dashboard/MobileMaintenance', [
            'maintenanceEnabled' => $setting->maintenance_enabled,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate(['maintenance_enabled' => ['required', 'boolean']]);
        $enabled = $request->boolean('maintenance_enabled');
        $message = $enabled ? 'New mobile orders are paused.' : 'New mobile orders are open.';

        DB::transaction(function () use ($enabled, $message) {
            $setting = MobileCheckoutSetting::query()->lockForUpdate()->findOrFail(MobileCheckoutSetting::ID);
            $previous = $setting->maintenance_enabled;

            if ($previous === $enabled) {
                return;
            }

            $setting->maintenance_enabled = $enabled;
            $setting->save();

            ActivityLog::log('updated', $message, $setting, [
                'maintenance_enabled' => $previous,
            ], [
                'maintenance_enabled' => $enabled,
            ]);
        }, 3);

        return redirect()->route('dashboard.super-admin.mobile-maintenance.index')->with('success', $message);
    }
}
