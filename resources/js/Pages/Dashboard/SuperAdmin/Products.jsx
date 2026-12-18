import { useEffect, useMemo, useState } from 'react'
import { Link, router } from '@inertiajs/react'
import { ArrowLeft, Clock, Package, Pencil, Plus, Search, Star, Trash2 } from 'lucide-react'
import SuperAdminOrAdminLayout from '../../../Layouts/SuperAdminOrAdminLayout'

function getProductsBaseRoute(userType) {
    if (userType === 'admin') return '/dashboard/admin/products'
    return '/dashboard/super-admin/products'
}

function getCategoriesRoute(userType) {
    if (userType === 'admin') return '/dashboard/admin/categories'
    return '/dashboard/super-admin/categories'
}

function getSubCategoriesRoute(userType) {
    if (userType === 'admin') return '/dashboard/admin/sub-categories'
    return '/dashboard/super-admin/sub-categories'
}

function getProductRequestsRoute(userType) {
    if (userType === 'admin') return '/dashboard/admin/product-requests'
    return '/dashboard/super-admin/product-requests'
}

function getInactiveProductsRoute(userType) {
    if (userType === 'admin') return '/dashboard/admin/products/inactive'
    return '/dashboard/super-admin/products/inactive'
}

export default function SuperAdminProducts({ auth, products = [], flash, pendingCount = 0, listing = 'active' }) {
    const isInactive = listing === 'inactive'
    const productsBase = getProductsBaseRoute(auth?.user?.user_type)
    const categoriesRoute = getCategoriesRoute(auth?.user?.user_type)
    const subCategoriesRoute = getSubCategoriesRoute(auth?.user?.user_type)
    const inactiveRoute = getInactiveProductsRoute(auth?.user?.user_type)

    const [searchQuery, setSearchQuery]           = useState('')
    const [categoryFilter, setCategoryFilter]     = useState('All')
    const [sortBy, setSortBy]                     = useState('date')
    const [itemsPerPage, setItemsPerPage]         = useState(10)
    const [currentPage, setCurrentPage]           = useState(1)
    const [showSuccessAlert, setShowSuccessAlert] = useState(true)
    const [showErrorAlert, setShowErrorAlert]     = useState(true)
    const [statusModal, setStatusModal]           = useState(null)
    const [updatingStatusId, setUpdatingStatusId] = useState(null)
    const [deleteModal, setDeleteModal]           = useState(null)
    const [deletingId, setDeletingId]             = useState(null)

    const normalizedProducts = useMemo(() => {
        return products.map(p => ({
            id:           p.id,
            productName:  p.product_name ?? '',
            brand:        p.brand ?? '',
            category:     p.category_name ?? '',
            unit:         p.weight && p.unit ? `${p.weight} ${p.unit}` : '',
            status:       (p.status ?? 'active').toLowerCase(),
            dateAdded:    p.created_at ?? null,
            createdBy:    p.created_by_name ?? '',
            photos:       Array.isArray(p.images) ? p.images : [],
            primaryIndex: p.primary_image_index ?? 0,
        }))
    }, [products])

    const categories = useMemo(() => {
        const cats = new Set(normalizedProducts.map(p => p.category).filter(Boolean))
        return ['All', ...Array.from(cats)]
    }, [normalizedProducts])

    const filtered = useMemo(() => {
        const q = searchQuery.trim().toLowerCase()
        return normalizedProducts.filter(p => {
            const matchSearch =
                !q ||
                p.productName.toLowerCase().includes(q) ||
                p.brand.toLowerCase().includes(q) ||
                p.category.toLowerCase().includes(q) ||
                String(p.id).includes(q)
            const matchCategory = categoryFilter === 'All' || p.category === categoryFilter
            return matchSearch && matchCategory
        })
    }, [normalizedProducts, searchQuery, categoryFilter])

    const sorted = useMemo(() => {
        const arr = [...filtered]
        arr.sort((a, b) => {
            if (sortBy === 'name') return a.productName.localeCompare(b.productName)
            if (sortBy === 'date') return new Date(b.dateAdded || 0) - new Date(a.dateAdded || 0)
            return 0
        })
        return arr
    }, [filtered, sortBy])

    const totalPages  = Math.max(1, Math.ceil(sorted.length / itemsPerPage))
    const startIndex  = (currentPage - 1) * itemsPerPage
    const displayed   = sorted.slice(startIndex, startIndex + itemsPerPage)

    useEffect(() => { setCurrentPage(1) }, [searchQuery, categoryFilter, sortBy, itemsPerPage])

    const filterClass = 'text-sm border border-[#E5E7EB] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#102059] focus:border-transparent px-4 py-2 bg-white'

    const openStatusModal = (product, nextStatus) => {
        setStatusModal({
            id: product.id,
            productName: product.productName,
            status: nextStatus,
        })
    }

    const closeStatusModal = () => {
        if (updatingStatusId) return
        setStatusModal(null)
    }

    const confirmStatusChange = () => {
        if (!statusModal || updatingStatusId) return
        setUpdatingStatusId(statusModal.id)
        router.patch(
            `${productsBase}/${statusModal.id}/status`,
            { status: statusModal.status },
            {
                preserveScroll: true,
                onFinish: () => {
                    setUpdatingStatusId(null)
                    setStatusModal(null)
                    setShowSuccessAlert(true)
                    setShowErrorAlert(true)
                },
            }
        )
    }

    const confirmDelete = () => {
        if (!deleteModal || deletingId) return
        setDeletingId(deleteModal.id)
        router.delete(`${productsBase}/${deleteModal.id}`, {
            preserveScroll: true,
            onFinish: () => {
                setDeletingId(null)
                setDeleteModal(null)
                setShowSuccessAlert(true)
                setShowErrorAlert(true)
            },
        })
    }

    return (
        <SuperAdminOrAdminLayout auth={auth} title={isInactive ? 'Inactive Products' : 'Products'}>
            <div>
                {isInactive && (
                    <Link
                        href={productsBase}
                        className="mb-6 inline-flex items-center gap-2 rounded-lg border border-[#E5E7EB] bg-white px-4 py-2 text-sm font-medium text-[#6B7280] transition-colors hover:bg-[#F9FAFB] hover:text-[#102059]"
                    >
                        <ArrowLeft className="h-4 w-4" /> Back to Product Catalog
                    </Link>
                )}
                {/* Flash success */}
                {flash?.success && showSuccessAlert && (
                    <div className="mb-4 flex items-center justify-between rounded-lg border border-[#00C950]/30 bg-[#00C950]/10 px-4 py-3">
                        <p className="text-sm font-medium text-[#00C950]">{flash.success}</p>
                        <button
                            type="button"
                            onClick={() => setShowSuccessAlert(false)}
                            className="ml-4 text-[#00C950] hover:opacity-70"
                        >
                            ×
                        </button>
                    </div>
                )}
                {flash?.error && showErrorAlert && (
                    <div className="mb-4 flex items-center justify-between rounded-lg border border-[#E20E28]/30 bg-[#E20E28]/10 px-4 py-3">
                        <p className="text-sm font-medium text-[#E20E28]">{flash.error}</p>
                        <button
                            type="button"
                            onClick={() => setShowErrorAlert(false)}
                            className="ml-4 text-[#E20E28] hover:opacity-70"
                        >
                            ×
                        </button>
                    </div>
                )}

                {/* Page header */}
                <div className="mb-6">
                    <h1 className="mb-1 text-2xl font-semibold text-[#102059]">
                        {isInactive ? 'Inactive Products' : 'Product Catalog'}
                    </h1>
                    <p className="text-sm text-[#6B7280]">
                        {isInactive
                            ? 'Products that have been disabled. They stay in the catalog, but Agrivets cannot restock them when they run out. Enable a product to return it to the catalog.'
                            : 'Manage the platform product catalog. Vendors can only add products listed here to their shop inventory. Disabled products are listed separately and cannot be restocked by Agrivets when they run out of stock.'}
                    </p>
                    {!isInactive && (
                    <div className="mt-4 flex flex-wrap gap-3">
                        <Link
                            href={`${productsBase}/create`}
                            className="inline-flex items-center justify-center gap-2 rounded-lg bg-[#102059] px-5 py-2 text-sm font-medium text-white transition-colors hover:bg-[#244693]"
                            style={{ backgroundColor: '#102059', border: '1px solid #102059' }}
                        >
                            <Plus className="h-4 w-4" />
                            Register Product
                        </Link>
                        <Link
                            href={categoriesRoute}
                            className="inline-flex items-center justify-center gap-2 rounded-lg border border-[#102059] px-5 py-2 text-sm font-medium text-white transition-colors hover:bg-[#F0F7FF]"
                            style={{ backgroundColor: '#102059', border: '1px solid #102059' }}
                        >
                            Go to Categories
                        </Link>
                        <Link
                            href={subCategoriesRoute}
                            className="inline-flex items-center justify-center gap-2 rounded-lg border border-[#102059] px-5 py-2 text-sm font-medium text-white transition-colors hover:bg-[#F0F7FF]"
                            style={{ backgroundColor: '#102059', border: '1px solid #102059' }}
                        >
                            Go to Sub-Categories
                        </Link>
                        <Link
                            href={auth?.user?.user_type === 'admin' ? '/dashboard/admin/selling-options' : '/dashboard/super-admin/selling-options'}
                            className="inline-flex items-center justify-center gap-2 rounded-lg border border-[#102059] px-5 py-2 text-sm font-medium text-white transition-colors hover:bg-[#F0F7FF]"
                            style={{ backgroundColor: '#102059', border: '1px solid #102059' }}
                        >
                            Go to Selling Options
                        </Link>
                        <Link
                            href={inactiveRoute}
                            className="inline-flex items-center justify-center gap-2 rounded-lg border border-[#102059] px-5 py-2 text-sm font-medium text-white transition-colors hover:bg-[#F0F7FF]"
                            style={{ backgroundColor: '#102059', border: '1px solid #102059' }}
                        >
                            Go to Inactive Products
                        </Link>
                        <Link
                            href={getProductRequestsRoute(auth?.user?.user_type)}
                            className="inline-flex items-center justify-center gap-2 rounded-lg border-2 border-[#D3A218] px-5 py-2 text-sm font-semibold text-[#D3A218] transition-colors hover:bg-[#FFFBF0]"
                        >
                            <Clock className="h-4 w-4" />
                            Product Requests
                            {pendingCount > 0 && (
                                <span className="rounded-full bg-[#D3A218] px-2 py-0.5 text-xs font-bold text-white">
                                    {pendingCount}
                                </span>
                            )}
                        </Link>
                    </div>
                    )}
                </div>

                {/* Filters */}
                <div className="mb-6">
                    <div className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                        {/* Search */}
                        <div className="relative max-w-md flex-1">
                            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[#9CA3AF]" />
                            <input
                                type="text"
                                placeholder="Search by name, brand, category..."
                                value={searchQuery}
                                onChange={e => setSearchQuery(e.target.value)}
                                className="w-full rounded-lg border border-[#E5E7EB] bg-white py-2 pl-10 pr-4 text-sm focus:border-transparent focus:outline-none focus:ring-2 focus:ring-[#102059]"
                            />
                        </div>

                        <div className="flex flex-wrap gap-3">
                            <select value={sortBy} onChange={e => setSortBy(e.target.value)} className={filterClass}>
                                <option value="date">Date Added</option>
                                <option value="name">Name A–Z</option>
                            </select>
                            <select value={categoryFilter} onChange={e => setCategoryFilter(e.target.value)} className={filterClass}>
                                {categories.map(c => (
                                    <option key={c} value={c}>{c === 'All' ? 'All Categories' : c}</option>
                                ))}
                            </select>
                            <select value={itemsPerPage} onChange={e => setItemsPerPage(Number(e.target.value))} className={filterClass}>
                                <option value={5}>Show 5</option>
                                <option value={10}>Show 10</option>
                                <option value={25}>Show 25</option>
                                <option value={50}>Show 50</option>
                            </select>
                        </div>
                    </div>
                </div>

                {/* Product list */}
                <div className="rounded-lg border border-[#E5E7EB] bg-white">
                    <div className="divide-y divide-[#E5E7EB]">
                        {displayed.length > 0 ? displayed.map(product => {
                            const primarySrc = product.photos[product.primaryIndex] ?? product.photos[0]
                            return (
                                <div key={product.id} className="flex items-center gap-3 px-6 py-4 transition-colors hover:bg-[#F8F9FB]">
                                    <Link href={`${productsBase}/${product.id}`} className="min-w-0 flex-1 cursor-pointer">
                                    <div className="flex items-center gap-4">
                                        {/* Thumbnail */}
                                        <div className="relative flex h-14 w-14 flex-shrink-0 items-center justify-center overflow-hidden rounded-lg border border-[#E5E7EB] bg-[#F0F2F5]">
                                            {primarySrc ? (
                                                <img
                                                    src={primarySrc}
                                                    alt={product.productName}
                                                    className="h-full w-full object-cover"
                                                />
                                            ) : (
                                                <Package className="h-6 w-6 text-[#9CA3AF]" />
                                            )}
                                            {/* Primary star badge */}
                                            {product.photos.length > 1 && (
                                                <div className="absolute bottom-0.5 right-0.5 rounded-full bg-[#D3A218] p-0.5">
                                                    <Star className="h-2.5 w-2.5 text-white" fill="white" />
                                                </div>
                                            )}
                                        </div>

                                        {/* Info grid */}
                                        <div className="grid flex-1 grid-cols-1 gap-4 md:grid-cols-[1fr_140px_120px_120px_120px]">
                                            {/* Name + brand */}
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-bold text-[#102059]">{product.productName}</p>
                                                <p className="truncate text-xs text-[#6B7280]">
                                                    {[product.brand, product.category, product.unit].filter(Boolean).join(' • ')}
                                                </p>
                                            </div>

                                            {/* Product ID */}
                                            <div className="flex items-center">
                                                <div>
                                                    <p className="text-xs font-semibold uppercase tracking-wider text-[#9CA3AF]">ID</p>
                                                    <p className="mt-0.5 font-mono text-xs text-[#9CA3AF]">#{product.id}</p>
                                                </div>
                                            </div>

                                            {/* Images count */}
                                            <div className="flex items-center">
                                                <div>
                                                    <p className="text-xs font-semibold uppercase tracking-wider text-[#9CA3AF]">Images</p>
                                                    <p className="mt-0.5 text-xs font-semibold text-[#102059]">{product.photos.length}</p>
                                                </div>
                                            </div>

                                            {/* Author */}
                                            <div className="flex items-center">
                                                <div className="min-w-0">
                                                    <p className="text-xs font-semibold uppercase tracking-wider text-[#9CA3AF]">Added by</p>
                                                    <p className="mt-0.5 truncate text-xs text-[#102059]">{product.createdBy || '—'}</p>
                                                </div>
                                            </div>

                                            {/* Status */}
                                            <div className="flex items-center">
                                                <span className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                                                    product.status === 'active'
                                                        ? 'bg-[#00C950]/10 text-[#00C950]'
                                                        : 'bg-[#F3F4F6] text-[#6B7280]'
                                                }`}>
                                                    {product.status === 'active' ? 'Active' : 'Inactive'}
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                    </Link>
                                    <div className="flex flex-shrink-0 items-center gap-2">
                                        <button
                                            type="button"
                                            onClick={() => openStatusModal(product, product.status === 'active' ? 'inactive' : 'active')}
                                            disabled={updatingStatusId === product.id}
                                            aria-pressed={product.status === 'active'}
                                            aria-label={product.status === 'active' ? `Disable ${product.productName}` : `Enable ${product.productName}`}
                                            className={`relative inline-flex h-6 w-11 shrink-0 items-center transition-colors duration-300 disabled:opacity-50 ${
                                                product.status === 'active' ? 'bg-[#00C950]' : 'bg-[#D1D5DB]'
                                            }`}
                                            style={{ borderRadius: '0.7rem' }}
                                        >
                                            <span
                                                className={`inline-block h-5 w-5 transform rounded-full bg-white shadow-sm transition-transform duration-300 ${
                                                    product.status === 'active' ? 'translate-x-[22px]' : 'translate-x-[2px]'
                                                }`}
                                            />
                                        </button>
                                        <Link
                                            href={`${productsBase}/${product.id}/edit`}
                                            className="inline-flex items-center gap-1.5 rounded-lg !bg-[#244693] px-3 py-2 text-xs font-semibold !text-white transition-colors hover:!bg-[#102059] hover:!text-white"
                                        >
                                            <Pencil className="h-3.5 w-3.5" />
                                            Edit
                                        </Link>
                                        <button
                                            type="button"
                                            onClick={() => setDeleteModal({ id: product.id, productName: product.productName })}
                                            disabled={deletingId === product.id}
                                            className="inline-flex items-center gap-1.5 rounded-lg bg-[#E20E28] px-3 py-2 text-xs font-semibold text-white transition-colors hover:bg-[#C10D23] disabled:opacity-50"
                                        >
                                            <Trash2 className="h-3.5 w-3.5" />
                                            Delete
                                        </button>
                                    </div>
                                </div>
                            )
                        }) : (
                            <div className="py-16 text-center">
                                <Package className="mx-auto mb-3 h-10 w-10 text-[#E5E7EB]" />
                                <p className="text-sm text-[#9CA3AF]">
                                    {isInactive ? 'No inactive products.' : 'No products found in the catalog.'}
                                </p>
                                {!isInactive && (
                                <Link
                                    href={`${productsBase}/create`}
                                    className="mt-3 inline-flex items-center gap-1.5 text-sm font-medium text-[#102059] hover:underline"
                                >
                                    <Plus className="h-4 w-4" /> Register the first product
                                </Link>
                                )}
                            </div>
                        )}
                    </div>
                </div>

                {/* Pagination */}
                <div className="mt-4 rounded-lg border border-[#E5E7EB] bg-white px-6 py-3">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <p className="text-xs text-[#6B7280]">
                            Showing{' '}
                            <span className="font-semibold text-[#102059]">
                                {sorted.length === 0 ? '0' : `${startIndex + 1}–${Math.min(startIndex + itemsPerPage, sorted.length)}`}
                            </span>{' '}
                            of <span className="font-semibold text-[#102059]">{sorted.length}</span> {isInactive ? 'inactive products' : 'products'}
                        </p>
                        {totalPages > 1 && (
                            <div className="flex items-center gap-2">
                                <button
                                    type="button"
                                    className="rounded-lg px-3 py-1.5 text-xs font-semibold text-[#65676B] transition-colors hover:bg-[#F0F2F5] disabled:cursor-not-allowed disabled:opacity-50"
                                    disabled={currentPage === 1}
                                    onClick={() => setCurrentPage(p => p - 1)}
                                >
                                    Previous
                                </button>
                                <span className="text-xs text-[#6B7280]">Page {currentPage} of {totalPages}</span>
                                <button
                                    type="button"
                                    className="rounded-lg px-3 py-1.5 text-xs font-semibold text-[#244693] transition-colors hover:bg-[#F0F2F5] disabled:cursor-not-allowed disabled:opacity-50"
                                    disabled={currentPage === totalPages}
                                    onClick={() => setCurrentPage(p => p + 1)}
                                >
                                    Next
                                </button>
                            </div>
                        )}
                    </div>
                </div>
            </div>

            {deleteModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                    <div className="w-full max-w-md rounded-lg border border-[#E5E7EB] bg-white p-6">
                        <h3 className="mb-2 text-lg font-bold text-[#102059]">Delete Product</h3>
                        <p className="mb-6 text-sm text-[#6B7280]">
                            Delete <span className="font-semibold text-[#102059]">{deleteModal.productName}</span>?
                            This removes it from the catalog and cannot be undone.
                            Shops that still have it in stock can sell what remains, but they cannot restock it.
                        </p>
                        <div className="flex justify-end gap-3">
                            <button
                                type="button"
                                onClick={() => !deletingId && setDeleteModal(null)}
                                disabled={Boolean(deletingId)}
                                className="rounded-lg border border-[#E5E7EB] bg-white px-4 py-2 text-sm font-medium text-[#6B7280] transition-colors hover:bg-[#F9FAFB] disabled:opacity-50"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                onClick={confirmDelete}
                                disabled={Boolean(deletingId)}
                                className="rounded-lg bg-[#E20E28] px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-[#C10D23] disabled:opacity-50"
                            >
                                {deletingId ? 'Deleting...' : 'Delete Product'}
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {statusModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                    <div className="w-full max-w-md rounded-lg border border-[#E5E7EB] bg-white p-6">
                        <h3 className="mb-2 text-lg font-bold text-[#102059]">
                            {statusModal.status === 'inactive' ? 'Disable Product' : 'Enable Product'}
                        </h3>
                        <p className="mb-6 text-sm text-[#6B7280]">
                            {statusModal.status === 'inactive' ? (
                                <>
                                    Disable <span className="font-semibold text-[#102059]">{statusModal.productName}</span>?
                                    It will be marked inactive and Agrivets will not be able to restock it when they run out of stock.
                                    Remaining shop inventory can still be sold.
                                </>
                            ) : (
                                <>
                                    Enable <span className="font-semibold text-[#102059]">{statusModal.productName}</span>?
                                    Agrivets will be able to add and restock this product again.
                                </>
                            )}
                        </p>
                        <div className="flex justify-end gap-3">
                            <button
                                type="button"
                                onClick={closeStatusModal}
                                disabled={Boolean(updatingStatusId)}
                                className="rounded-lg border border-[#E5E7EB] bg-white px-4 py-2 text-sm font-medium text-[#6B7280] transition-colors hover:bg-[#F9FAFB] disabled:opacity-50"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                onClick={confirmStatusChange}
                                disabled={Boolean(updatingStatusId)}
                                className={`rounded-lg px-4 py-2 text-sm font-medium text-white transition-colors disabled:opacity-50 ${
                                    statusModal.status === 'inactive'
                                        ? 'bg-[#E20E28] hover:bg-[#C10D23]'
                                        : 'bg-[#00C950] hover:bg-[#00B548]'
                                }`}
                            >
                                {updatingStatusId
                                    ? 'Saving...'
                                    : statusModal.status === 'inactive'
                                        ? 'Disable Product'
                                        : 'Enable Product'}
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </SuperAdminOrAdminLayout>
    )
}
