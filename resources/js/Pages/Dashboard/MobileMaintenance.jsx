import { useState } from 'react'
import { router } from '@inertiajs/react'
import SuperAdminKlasmeytLayout from '../../Layouts/SuperAdminKlasmeytLayout'

const MAINTENANCE_URL = '/dashboard/super-admin/mobile-maintenance'

export default function MobileMaintenance({ auth, maintenanceEnabled, flash, errors }) {
    const [saving, setSaving] = useState(false)
    const error = errors?.maintenance_enabled ?? flash?.error
    const action = maintenanceEnabled ? 'Resume new orders' : 'Pause new orders'

    const updateMaintenance = () => {
        if (!maintenanceEnabled && !window.confirm('Pause new Agrivet and farm orders on the mobile app?')) return

        router.patch(MAINTENANCE_URL, { maintenance_enabled: !maintenanceEnabled }, {
            preserveScroll: true,
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
        })
    }

    return (
        <SuperAdminKlasmeytLayout auth={auth} title="Mobile Maintenance">
            <div className="mx-auto w-full max-w-3xl">
                <h1 className="mb-5 text-3xl font-bold tracking-tight text-[#102059]">Mobile Maintenance</h1>

                {flash?.success && !error && (
                    <p role="status" className="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
                        {flash.success}
                    </p>
                )}
                {error && (
                    <p role="alert" className="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                        {error}
                    </p>
                )}

                <section className="flex flex-col gap-5 rounded-xl border border-[#E5E7EB] bg-white p-5 shadow-sm sm:p-7">
                    <div className="flex flex-wrap items-center gap-3">
                        <h2 className="text-xl font-bold text-[#102059]">New mobile orders</h2>
                        <span className={`rounded-full px-2.5 py-1 text-xs font-semibold ${maintenanceEnabled ? 'bg-amber-100 text-amber-900' : 'bg-green-100 text-green-800'}`}>
                            {maintenanceEnabled ? 'Paused' : 'Open'}
                        </span>
                    </div>
                    <p className="text-sm text-[#4B5563]">
                        Pause order placement for Agrivet and farm checkout. Customers can still browse, manage carts, get quotes, and pay for existing orders.
                    </p>
                    <button
                        type="button"
                        disabled={saving}
                        onClick={updateMaintenance}
                        className="self-start rounded-lg bg-[#244693] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#102059] disabled:opacity-60"
                    >
                        {saving ? 'Saving…' : action}
                    </button>
                </section>
            </div>
        </SuperAdminKlasmeytLayout>
    )
}
