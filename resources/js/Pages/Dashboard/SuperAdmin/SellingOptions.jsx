import React, { useRef, useState } from 'react'
import { ArrowLeft, Plus } from 'lucide-react'
import { PackedDeliveryWeight } from '../../../Components/CatalogSellingOptions'
import { Link, router, useForm } from '@inertiajs/react'
import SuperAdminOrAdminLayout from '../../../Layouts/SuperAdminOrAdminLayout'

const empty = {
    label: '', amount_per_purchase: '', amount_unit: '', delivery_weight_kg: '', is_active: true,
}

const fields = [
    ['label', 'Option name', 'text', 'e.g. 25 kg sack', 'Enter the name buyers will see.'],
    ['amount_per_purchase', 'Default amount per purchase', 'number', 'e.g. 25', 'Enter how much one purchase contains. Leave blank if this varies by product.'],
    ['amount_unit', 'Default amount unit', 'text', 'e.g. kg or piece', 'Enter the unit for the amount above. For example, use kg for a sack containing 25 kg.'],
]

export default function SellingOptions({ auth, options, base, flash }) {
    const catalogRoute = auth?.user?.user_type === 'admin' ? '/dashboard/admin/products' : '/dashboard/super-admin/products'
    const [editing, setEditing] = useState(null)
    const form = useForm(empty)
    const dialog = useRef(null)

    function choose(option) {
        setEditing(option?.id ?? null)
        form.setData(option ? Object.fromEntries(
            Object.keys(empty).map(key => [key, option[key] ?? empty[key]])
        ) : empty)
        form.clearErrors()
        if (!dialog.current.open) dialog.current.showModal()
    }

    function close() {
        dialog.current.close()
    }

    function save(event) {
        event.preventDefault()
        const settings = { preserveScroll: true, onSuccess: close }
        if (editing) form.put(base + '/' + editing, settings)
        else form.post(base, settings)
    }

    return (
        <SuperAdminOrAdminLayout auth={auth} title="Selling Options">
            <Link href={catalogRoute}
                className="mb-6 inline-flex items-center gap-2 rounded-lg border border-[#E5E7EB] bg-white px-4 py-2 text-sm font-medium text-[#6B7280] transition-colors hover:bg-[#F9FAFB] hover:text-[#102059]">
                <ArrowLeft className="h-4 w-4" /> Back to Product Catalog
            </Link>
            {flash?.success && (
                <p role="status" className="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
                    {flash.success}
                </p>
            )}
            <header className="mb-6">
                <h1 className="mb-1 text-2xl font-semibold text-[#102059]">Selling Options</h1>
                <p className="text-sm text-[#6B7280]">Manage the selling options available in the product catalog.</p>
                <button type="button" onClick={() => choose(null)}
                    className="mt-4 inline-flex items-center gap-2 rounded-lg bg-[#102059] px-5 py-2 text-sm font-medium text-white transition-colors hover:bg-[#244693]">
                    <Plus className="h-4 w-4" /> Add Selling Option
                </button>
            </header>
            <dialog ref={dialog} aria-labelledby="selling-option-dialog-title"
                onCancel={event => { if (form.processing) event.preventDefault() }}
                className="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-[500px] overflow-auto rounded border-0 bg-transparent p-0 backdrop:bg-black/50">
                <div className="modal-content">
                    <div className="modal-header">
                        <h4 id="selling-option-dialog-title" className="modal-title">
                            {editing ? 'Edit Selling Option' : 'Add New Selling Option'}
                        </h4>
                        <button type="button" className="close" onClick={close} disabled={form.processing}
                            aria-label="Close selling option form"><span aria-hidden="true">&times;</span></button>
                    </div>
                    <form onSubmit={save}>
                        <div className="modal-body">
                            {fields.map(([name, label, type, placeholder, hint]) => (
                                <div key={name} className="form-group">
                                    <label htmlFor={'selling-option-' + name}>
                                        {label}{name === 'label' && <span className="text-danger"> *</span>}
                                    </label>
                                    <input id={'selling-option-' + name} type={type}
                                        className={form.errors[name] ? 'form-control is-invalid' : 'form-control'}
                                        step={type === 'number' ? 'any' : undefined} required={name === 'label'}
                                        placeholder={placeholder} aria-describedby={'selling-option-hint-' + name}
                                        value={form.data[name]} onChange={event => form.setData(name, event.target.value)} />
                                    <small id={'selling-option-hint-' + name} className="form-text text-muted">{hint}</small>
                                    {form.errors[name] && <div className="invalid-feedback">{form.errors[name]}</div>}
                                </div>
                            ))}
                            <div className="form-group">
                                <PackedDeliveryWeight key={editing ?? 'new'} label="Default packed delivery weight"
                                    controlClassName="form-control"
                                    hint="Enter what one unit weighs with packaging. Choose g or kg. Leave blank if this varies by product."
                                    value={form.data.delivery_weight_kg} onChange={value => form.setData('delivery_weight_kg', value)} />
                                {form.errors.delivery_weight_kg && <div className="invalid-feedback d-block">{form.errors.delivery_weight_kg}</div>}
                            </div>
                            <div className="form-group">
                                <label htmlFor="selling-option-status">Status <span className="text-danger">*</span></label>
                                <select id="selling-option-status" required aria-describedby="selling-option-status-hint"
                                    className={form.errors.is_active ? 'form-control is-invalid' : 'form-control'}
                                    value={form.data.is_active ? 'active' : 'inactive'}
                                    onChange={event => form.setData('is_active', event.target.value === 'active')}>
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                                <small id="selling-option-status-hint" className="form-text text-muted">
                                    Active options appear in the product registration form.
                                </small>
                                {form.errors.is_active && <div className="invalid-feedback">{form.errors.is_active}</div>}
                            </div>
                        </div>
                        <div className="modal-footer">
                            <button type="button" className="btn btn-secondary" onClick={close} disabled={form.processing}>
                                Cancel
                            </button>
                            <button type="submit" className="btn btn-primary" disabled={form.processing}>
                                {form.processing ? 'Saving...' : editing ? 'Save Changes' : 'Create Selling Option'}
                            </button>
                        </div>
                    </form>
                </div>
            </dialog>
            <ul className="divide-y rounded-lg border bg-white">
                {options.map(option => (
                    <li key={option.id} className="flex flex-wrap items-center justify-between gap-3 p-4">
                        <div>
                            <strong>{option.label}</strong>
                            <p>{option.is_active ? 'Active' : 'Inactive'} / {option.catalog_options_count} products</p>
                            {option.amount_per_purchase && <p>{option.amount_per_purchase} {option.amount_unit}</p>}
                            {option.delivery_weight_kg && <p>{option.delivery_weight_kg} kg packed</p>}
                        </div>
                        <div className="flex gap-4">
                            <button type="button" onClick={() => choose(option)}>Edit</button>
                            {(!option.catalog_options_count || option.is_active) && (
                                <button type="button" className="text-red-700" onClick={() => {
                                    const action = option.catalog_options_count ? 'Deactivate' : 'Delete'
                                    if (window.confirm(action + ' ' + option.label + '?')) {
                                        router.delete(base + '/' + option.id, { preserveScroll: true })
                                    }
                                }}>{option.catalog_options_count ? 'Deactivate' : 'Delete'}</button>
                            )}
                        </div>
                    </li>
                ))}
                {!options.length && <li className="p-4">No selling options yet.</li>}
            </ul>
        </SuperAdminOrAdminLayout>
    )
}
