import React, { useId, useState } from 'react'
import { Link, usePage } from '@inertiajs/react'

const fields = [
    ['amount_per_purchase', 'Amount per purchase', 'number'],
    ['amount_unit', 'Amount unit', 'text'],
]

export function PackedDeliveryWeight({ value, onChange, label = 'Packed delivery weight', hint, controlClassName }) {
    const hintId = useId()
    const [unit, setUnit] = useState('kg')
    const factor = unit === 'g' ? 1000 : 1
    const displayed = value === '' || value == null ? '' : Number((Number(value) * factor).toFixed(6))

    return (
        <div className="grid grid-cols-[1fr_auto] items-end gap-2">
            <label className="grid gap-1">
                {label}
                <input className={controlClassName ?? "w-full rounded border p-2"} type="number" min="0" step="any"
                    placeholder={unit === 'kg' ? 'e.g. 25.2' : 'e.g. 220'}
                    aria-describedby={hint ? hintId : undefined}
                    value={displayed} onChange={event => onChange(event.target.value === ''
                        ? '' : Number(event.target.value) / factor)} />
            </label>
            <label className="grid gap-1">
                Weight unit
                <select className={controlClassName ?? "rounded border p-2"} value={unit} onChange={event => setUnit(event.target.value)}>
                    <option value="kg">kg</option>
                    <option value="g">g</option>
                </select>
            </label>
            {hint && <p id={hintId} className="col-span-2 text-xs text-[#6B7280]">{hint}</p>}
        </div>
    )
}

export default function CatalogSellingOptions({ presets, form }) {
    const rows = form.data.selling_options
    const { auth } = usePage().props
    const role = auth?.user?.user_type
    const settingsUrl = role === 'super_admin' ? '/dashboard/super-admin/selling-options'
        : role === 'admin' ? '/dashboard/admin/selling-options' : null
    const choices = [
        ...presets,
        ...rows.filter(row => !presets.some(preset => preset.id === row.selling_option_id))
            .map(row => ({ ...row, id: row.selling_option_id })),
    ]

    return (
        <fieldset className="mb-5 grid gap-3 rounded-lg border p-4">
            <legend className="px-2 font-semibold">Allowed Selling Options</legend>
            {!choices.length && (
                <p className="text-sm text-gray-600">
                    No selling options are available yet.
                    {settingsUrl && (
                        <> <Link href={settingsUrl} className="font-medium text-green-800 underline">
                            Manage selling options
                        </Link></>
                    )}
                </p>
            )}
            {Object.entries(form.errors).filter(([key]) => key.startsWith('selling_options'))
                .map(([key, message]) => <p key={key} className="text-red-700">{message}</p>)}
            {choices.map(preset => {
                const row = rows.find(option => option.selling_option_id === preset.id)
                return (
                    <div key={preset.id}>
                        <label className="flex items-center gap-2">
                            <input type="checkbox" checked={Boolean(row?.is_active)}
                                onChange={event => {
                                    const active = event.target.checked
                                    const next = row
                                        ? rows.map(option => option === row ? { ...option, is_active: active } : option)
                                        : [...rows, {
                                            selling_option_id: preset.id, label: preset.label, is_active: active,
                                            amount_per_purchase: preset.amount_per_purchase ?? '',
                                            amount_unit: preset.amount_unit ?? '',
                                            delivery_weight_kg: preset.delivery_weight_kg ?? '',
                                        }]
                                    form.setData('selling_options', next.filter(option => option.id || option.is_active))
                                }} />
                            {row?.label ?? preset.label}
                        </label>
                        {row?.is_active && (
                            <div className="mt-2 grid gap-2 sm:grid-cols-3">
                                {fields.map(([key, label, type]) => (
                                    <label key={key} className="grid gap-1">
                                        {label}
                                        <input className="rounded border p-2" type={type}
                                            step={type === 'number' ? 'any' : undefined} value={row[key]}
                                            onChange={event => form.setData('selling_options', rows.map(option =>
                                                option === row ? { ...option, [key]: event.target.value } : option
                                            ))} />
                                    </label>
                                ))}
                                <PackedDeliveryWeight value={row.delivery_weight_kg}
                                    onChange={weight => form.setData('selling_options', rows.map(option =>
                                        option === row ? { ...option, delivery_weight_kg: weight } : option
                                    ))} />
                            </div>
                        )}
                    </div>
                )
            })}
        </fieldset>
    )
}
