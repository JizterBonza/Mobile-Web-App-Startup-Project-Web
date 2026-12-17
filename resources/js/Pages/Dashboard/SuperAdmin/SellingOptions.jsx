import React, { useEffect, useMemo, useRef, useState } from 'react'
import { ArrowLeft, Plus, Search, Tag, Pencil, Power, Trash2 } from 'lucide-react'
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

    const [searchQuery, setSearchQuery] = useState('')
    const [statusFilter, setStatusFilter] = useState('All')
    const [itemsPerPage, setItemsPerPage] = useState(10)
    const [page, setCurrentPage] = useState(1)

    const filtered = useMemo(() => {
      const q = searchQuery.trim().toLowerCase()
      return options.filter(option => {
        const matchSearch = !q || option.label.toLowerCase().includes(q) || (`#${option.id}`).includes(q)
        const matchStatus = statusFilter === 'All' || (option.is_active ? 'active' : 'inactive') === statusFilter.toLowerCase()
        return matchSearch && matchStatus
      })
    }, [options, searchQuery, statusFilter])

    const totalPages = Math.max(1, Math.ceil(filtered.length / itemsPerPage))
    const currentPage = Math.min(page, totalPages)
    const startIndex = (currentPage - 1) * itemsPerPage
    const displayed  = filtered.slice(startIndex, startIndex + itemsPerPage)

    useEffect(() => setCurrentPage(1), [searchQuery, statusFilter, itemsPerPage])

    const filterClass = 'text-sm border border-[#E5E7EB] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#102059] focus:border-transparent px-4 py-2 bg-white'

    function removeOption(option) {
        const action = option.catalog_options_count ? 'Deactivate' : 'Delete'
        if (window.confirm(action + ' ' + option.label + '?')) {
            router.delete(base + '/' + option.id, { preserveScroll: true })
        }
    }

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
                <div className="mt-4">
                <button type="button" onClick={() => choose(null)}
                        className="inline-flex items-center gap-2 rounded-lg bg-[#102059] px-5 py-2 text-sm font-medium text-white transition-colors hover:bg-[#244693]">
                        <Plus className="h-4 w-4" /> Add Selling Option
                    </button>
            </div>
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
            {/* Filters */}
            <div className="mb-6 flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
              <div className="relative max-w-md flex-1">
                <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[#9CA3AF]" />
                <input
                  type="search" aria-label="Search selling options by name or ID"
                  placeholder="Search by name or ID..."
                  value={searchQuery}
                  onChange={e => setSearchQuery(e.target.value)}
                  className="w-full rounded-lg border border-[#E5E7EB] bg-white py-2 pl-10 pr-4 text-sm focus:border-transparent focus:outline-none focus:ring-2 focus:ring-[#102059]"
                />
              </div>
              <div className="flex flex-wrap gap-3">
                <select aria-label="Filter by status" value={statusFilter} onChange={e => setStatusFilter(e.target.value)} className={filterClass}>
                  <option value="All">All Status</option>
                  <option value="active">Active</option>
                  <option value="inactive">Inactive</option>
                </select>
                <select aria-label="Selling options per page" value={itemsPerPage} onChange={e => setItemsPerPage(Number(e.target.value))} className={filterClass}>
                  <option value={5}>Show 5</option>
                  <option value={10}>Show 10</option>
                  <option value={25}>Show 25</option>
                  <option value={50}>Show 50</option>
                </select>
              </div>
            </div>

            {/* Selling option list */}
            <div className="rounded-lg border border-[#E5E7EB] bg-white">
              <div className="divide-y divide-[#E5E7EB]">
                {displayed.length > 0 ? displayed.map(option => (
                  <div key={option.id} className="px-6 py-4 transition-colors hover:bg-[#F8F9FB]">
                    <div className="flex items-center gap-4">
                      {/* Icon */}
                      <div className="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-lg border border-[#E5E7EB] bg-[#F0F2F5]">
                        <Tag className="h-5 w-5 text-[#9CA3AF]" />
                      </div>

                      {/* Info */}
                      <div className="grid min-w-0 flex-1 grid-cols-1 gap-4 lg:grid-cols-[1fr_100px_100px_160px_80px]">
                        <div className="min-w-0">
                          <p className="truncate text-sm font-bold text-[#102059]">{option.label}</p>
                          <p className="break-words text-xs text-[#6B7280]">
                            {[
                              option.amount_per_purchase && `${Number(option.amount_per_purchase)} ${option.amount_unit || ''}`,
                              option.delivery_weight_kg && `${Number(option.delivery_weight_kg)} kg packed`,
                            ].filter(Boolean).join(' · ') || '—'}
                          </p>
                        </div>
                        <div className="flex items-center">
                          <div>
                            <p className="text-xs font-semibold uppercase tracking-wider text-[#9CA3AF]">Products</p>
                            <p className="mt-0.5 text-xs text-[#102059]">{option.catalog_options_count}</p>
                          </div>
                        </div>
                        <div className="flex items-center">
                          <div>
                            <p className="text-xs font-semibold uppercase tracking-wider text-[#9CA3AF]">ID</p>
                            <p className="mt-0.5 font-mono text-xs text-[#9CA3AF]">#{option.id}</p>
                          </div>
                        </div>
                        <div className="flex items-center">
                          <div>
                            <p className="text-xs font-semibold uppercase tracking-wider text-[#9CA3AF]">Added</p>
                            <p className="mt-0.5 text-xs text-[#102059]">{option.created_at ? new Date(option.created_at).toLocaleDateString() : '—'}</p>
                          </div>
                        </div>
                        <div className="flex items-center">
                          <span className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                            option.is_active ? 'bg-[#00C950]/10 text-[#00C950]' : 'bg-[#F3F4F6] text-[#6B7280]'
                          }`}>
                            {option.is_active ? 'Active' : 'Inactive'}
                          </span>
                        </div>
                      </div>

                      {/* Actions */}
                      <div className="flex w-[72px] flex-shrink-0 items-center gap-2">
                        <button
                          type="button"
                          onClick={() => choose(option)}
                          className="flex h-8 w-8 items-center justify-center rounded-lg border border-[#E5E7EB] text-[#6B7280] transition-colors hover:border-[#102059] hover:text-[#102059]"
                          title="Edit" aria-label={`Edit ${option.label}`}
                        >
                          <Pencil className="h-3.5 w-3.5" />
                        </button>
                        {(!option.catalog_options_count || option.is_active) && (
                          <button
                            type="button"
                            onClick={() => removeOption(option)}
                            className="flex h-8 w-8 items-center justify-center rounded-lg border border-[#E5E7EB] text-[#6B7280] transition-colors hover:border-[#E20E28] hover:text-[#E20E28]"
                            title={option.catalog_options_count ? 'Deactivate' : 'Delete'}
                            aria-label={`${option.catalog_options_count ? 'Deactivate' : 'Delete'} ${option.label}`}
                          >
                            {option.catalog_options_count ? <Power className="h-3.5 w-3.5" /> : <Trash2 className="h-3.5 w-3.5" />}
                          </button>
                        )}
                      </div>
                    </div>
                  </div>
                )) : (
                  <div className="py-16 text-center">
                    <Tag className="mx-auto mb-3 h-10 w-10 text-[#E5E7EB]" />
                    <p className="text-sm text-[#9CA3AF]">No selling options found.</p>
                  </div>
                )}
              </div>
            </div>

            {/* Pagination */}
            <div className="mt-4 rounded-lg border border-[#E5E7EB] bg-white px-6 py-3">
              <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p className="text-xs text-[#6B7280]">
                  Showing <span className="font-semibold text-[#102059]">
                    {filtered.length === 0 ? '0' : `${startIndex + 1}–${Math.min(startIndex + itemsPerPage, filtered.length)}`}
                  </span> of <span className="font-semibold text-[#102059]">{filtered.length}</span> selling options
                </p>
                {totalPages > 1 && (
                  <div className="flex items-center gap-2">
                    <button type="button" disabled={currentPage === 1} onClick={() => setCurrentPage(currentPage - 1)}
                      className="rounded-lg px-3 py-1.5 text-xs font-semibold text-[#65676B] transition-colors hover:bg-[#F0F2F5] disabled:cursor-not-allowed disabled:opacity-50">
                      Previous
                    </button>
                    <span className="text-xs text-[#6B7280]">Page {currentPage} of {totalPages}</span>
                    <button type="button" disabled={currentPage === totalPages} onClick={() => setCurrentPage(currentPage + 1)}
                      className="rounded-lg px-3 py-1.5 text-xs font-semibold text-[#244693] transition-colors hover:bg-[#F0F2F5] disabled:cursor-not-allowed disabled:opacity-50">
                      Next
                    </button>
                  </div>
                )}
              </div>
            </div>
        </SuperAdminOrAdminLayout>
    )
}
