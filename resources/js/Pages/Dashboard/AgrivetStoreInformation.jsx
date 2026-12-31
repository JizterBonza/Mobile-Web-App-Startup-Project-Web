import { useOrderUpdates } from '../../hooks/useOrderUpdates'
import { subscribePrivate } from '../../echo'
import { scheduleMessagingReload } from '../../messaging/scheduleMessagingReload'
import { useEffect, useMemo, useRef, useState } from 'react'
import { Link, router } from '@inertiajs/react'
import {
  ArrowLeft,
  CheckCircle,
  ChevronDown,
  Clock,
  Download,
  Filter,
  Heart,
  Info,
  LayoutGrid,
  List,
  MapPin,
  Package,
  Pencil,
  Plus,
  Search,
  ShoppingCart,
  Star,
  Store,
  Trash2,
  TrendingUp,
  UserCog,
  UserPlus,
  Users,
  Wallet,
  X,
} from 'lucide-react'
import {
  Bar,
  BarChart,
  CartesianGrid,
  Legend,
  Line,
  LineChart,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts'
import { AnimatePresence, motion } from 'motion/react'
import OwnerManagerKlasmeytLayout from '../../Layouts/OwnerManagerKlasmeytLayout'
import SuperAdminOrAdminLayout from '../../Layouts/SuperAdminOrAdminLayout'
import VendorKlasmeytLayout from '../../Layouts/VendorKlasmeytLayout'
import PinLocationMap from '../../Components/PinLocationMap'
import OwnerManagerOrdersPanel from '../../Components/Dashboard/OwnerManagerOrdersPanel'
import AgrivetBrandingModal from '../../Components/Dashboard/AgrivetBrandingModal'
import HalfDayHoursFields from '../../Components/HalfDayHoursFields'
import { downloadProductListingsExcel, downloadProductListingsPdf } from '../../utils/productListingsReport'
import { storageUrl } from '../../utils/storageUrl'
import { formatHalfDaySchedule, halfDayError, parseHalfDaySchedule } from '../../utils/storeSchedule'

const tabOrder = ['about', 'vendors', 'products', 'insights']
const vendorTabOrder = ['about', 'products', 'orders']

const DAY_ORDER = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']

function formatOperatingDays(days) {
  if (!days || days.length === 0) return ''
  const sorted = [...days].sort((a, b) => DAY_ORDER.indexOf(a) - DAY_ORDER.indexOf(b))
  const indices = sorted.map((d) => DAY_ORDER.indexOf(d))
  const consecutive = indices.length > 1 && indices.every((v, i, arr) => i === 0 || v === arr[i - 1] + 1)
  return consecutive ? `${sorted[0]} - ${sorted[sorted.length - 1]}` : sorted.join(', ')
}

function formatOperatingHours(opening, closing) {
  if (!opening || !closing) return ''
  const fmt = (t) => {
    const [h, m] = t.split(':').map(Number)
    const period = h >= 12 ? 'PM' : 'AM'
    const display = h === 0 ? 12 : h > 12 ? h - 12 : h
    return `${display}:${String(m).padStart(2, '0')} ${period}`
  }
  return `${fmt(opening)} - ${fmt(closing)}`
}

function parseOperatingDays(str) {
  if (!str) return []
  const rangeMatch = str.trim().match(/^(\w+)\s*-\s*(\w+)$/)
  if (rangeMatch) {
    const start = DAY_ORDER.indexOf(rangeMatch[1])
    const end = DAY_ORDER.indexOf(rangeMatch[2])
    if (start !== -1 && end !== -1 && start <= end) return DAY_ORDER.slice(start, end + 1)
  }
  return str.split(',').map((d) => d.trim()).filter((d) => DAY_ORDER.includes(d))
}

function parseTimeToInput(timeStr) {
  if (!timeStr) return ''
  const match = timeStr.trim().match(/^(\d{1,2}):(\d{2})\s*(AM|PM)$/i)
  if (!match) return ''
  let hours = parseInt(match[1])
  const minutes = match[2]
  const period = match[3].toUpperCase()
  if (period === 'PM' && hours !== 12) hours += 12
  if (period === 'AM' && hours === 12) hours = 0
  return `${String(hours).padStart(2, '0')}:${minutes}`
}

function scheduleFieldsFromShop(shop) {
  const hoursParts = shop?.operating_hours ? String(shop.operating_hours).split(' - ') : []
  const halfDay = parseHalfDaySchedule(shop?.half_day_schedule)
  return {
    operatingDays: parseOperatingDays(shop?.operating_days),
    openingTime: hoursParts[0] ? parseTimeToInput(hoursParts[0]) : '',
    closingTime: hoursParts[1] ? parseTimeToInput(hoursParts[1]) : '',
    halfDay: halfDay.day,
    halfDayOpening: halfDay.opening,
    halfDayClosing: halfDay.closing,
  }
}

function vendorDisplayName(v) {
  const mid = v.middle_name ? `${v.middle_name} ` : ''
  return `${v.first_name} ${mid}${v.last_name}`.trim() || '—'
}

function vendorInitials(v) {
  const name = vendorDisplayName(v)
  const parts = name.split(' ').filter(Boolean)
  return (parts[0]?.[0] || '') + (parts[1]?.[0] || parts[0]?.[1] || '')
}

function asTitleStatus(s) {
  if (!s) return ''
  return s.charAt(0).toUpperCase() + s.slice(1)
}

function reviewCustomerName(review) {
  return review.customer_name || review.customerName || 'Customer'
}

function reviewInitials(review) {
  const name = reviewCustomerName(review)
  const parts = name.split(' ').filter(Boolean)
  return (parts[0]?.[0] || '') + (parts[1]?.[0] || parts[0]?.[1] || '')
}

function formatReviewDate(dateStr) {
  if (!dateStr) return ''
  return new Date(dateStr).toLocaleDateString('en-US', {
    year: 'numeric',
    month: 'long',
    day: 'numeric',
  })
}

const EMPTY_PERIOD_INSIGHTS = {
  newCustomers: 0,
  returningCustomers: 0,
  totalCustomers: 0,
  retentionRate: null,
  orderCount: 0,
  productsSold: 0,
  revenue: 0,
  trends: {},
  customerChart: [],
  revenueChart: [],
}

function getPeriodInsights(storeInsights, period) {
  return storeInsights?.[period] ?? EMPTY_PERIOD_INSIGHTS
}

function initialInsightsPeriod(storeInsights) {
  const periods = ['weekly', 'monthly', 'yearly']
  return periods.find((period) => Number(storeInsights?.[period]?.orderCount) > 0) ?? 'weekly'
}

function formatInsightNumber(value) {
  if (value == null) return '0'
  return Number(value).toLocaleString()
}

function formatInsightCurrency(amount) {
  if (amount == null || amount === 0) return '₱0'
  if (amount >= 1_000_000) return `₱${(amount / 1_000_000).toFixed(2)}M`
  if (amount >= 1_000) return `₱${(amount / 1_000).toFixed(1)}K`
  return `₱${Number(amount).toLocaleString()}`
}

function formatRetentionRate(value) {
  if (value == null) return '—'
  return `${value}%`
}

function parseShopAddress(shopAddress) {
  if (!shopAddress?.trim()) return { street: '', barangay: '' }
  const commaIndex = shopAddress.indexOf(',')
  if (commaIndex === -1) return { street: shopAddress.trim(), barangay: '' }
  return {
    street: shopAddress.slice(0, commaIndex).trim(),
    barangay: shopAddress.slice(commaIndex + 1).trim(),
  }
}

function formatShopAddress(street, barangay) {
  return [street, barangay].filter((part) => part?.trim()).join(', ')
}

function InsightTrendBadge({ trend }) {
  if (trend == null || trend === '') return null
  return (
    <div className="flex items-center gap-1 text-xs font-semibold text-[#00C950]">
      <TrendingUp className="w-3.5 h-3.5" />
      {`${Math.abs(Number(trend))}%`}
    </div>
  )
}

function InsightChartEmpty({ message = 'No data available for this period' }) {
  return (
    <div className="flex items-center justify-center h-[350px] text-sm text-[#65676B]">
      {message}
    </div>
  )
}

const PLACEHOLDER_PRODUCT_IMAGE =
  'https://images.unsplash.com/photo-1516382799247-87df95d790b7?auto=format&fit=crop&w=400&q=60'

const LISTING_IMAGE_FALLBACK =
  "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='400' height='400' viewBox='0 0 400 400'%3E%3Crect width='400' height='400' fill='%23F3F4F6'/%3E%3Cg transform='translate(200,200)'%3E%3Crect x='-60' y='-70' width='120' height='120' rx='8' fill='%23D1D5DB' stroke='%239CA3AF' stroke-width='3'/%3E%3Cpath d='M -40,-50 L -40,-30 M 0,-50 L 0,-30 M 40,-50 L 40,-30' stroke='%239CA3AF' stroke-width='3' stroke-linecap='round'/%3E%3Crect x='-60' y='-70' width='120' height='25' rx='8' fill='%239CA3AF'/%3E%3C/g%3E%3C/svg%3E"

function resolveCatalogImageUrl(image) {
  if (!image || typeof image !== 'string') return PLACEHOLDER_PRODUCT_IMAGE
  return storageUrl(image) || PLACEHOLDER_PRODUCT_IMAGE
}

function mapCatalogToRegisteredProduct(entry) {
  const images = Array.isArray(entry.images) ? entry.images : []
  const primaryIdx = entry.primary_image_index ?? 0
  const photos = images.length > 0 ? images.map(resolveCatalogImageUrl) : [PLACEHOLDER_PRODUCT_IMAGE]
  const image = photos[primaryIdx] || photos[0] || PLACEHOLDER_PRODUCT_IMAGE
  const unit = [entry.weight, entry.unit].filter((v) => v != null && v !== '').join(' ') || 'unit'

  return {
    id: entry.id,
    productId: entry.id,
    selling_options: entry.selling_options ?? [],
    productName: entry.product_name || '',
    brand: entry.brand || '',
    category: entry.category_name || 'Uncategorized',
    unit,
    description: entry.description || '',
    image,
    photos,
    primaryPhotoIndex: primaryIdx,
  }
}

function catalogProductMatchesSearch(product, query) {
  const q = query.toLowerCase()
  return (
    product.productName.toLowerCase().includes(q) ||
    product.category.toLowerCase().includes(q) ||
    product.brand.toLowerCase().includes(q)
  )
}

function getListingImageSrc(listing) {
  const idx = listing.primaryPhotoIndex || 0
  const photo = listing.photos?.[idx] || listing.photos?.[0]
  return photo ? resolveCatalogImageUrl(photo) : LISTING_IMAGE_FALLBACK
}

function getEffectiveDiscount(listing) {
  if (!listing.discountPercent) return 0
  if (listing.discountType === 'timed') {
    const expiresAt = listing.discountExpiration
      ?? (listing.discountExpiresAt ? new Date(listing.discountExpiresAt).getTime() : null)
    if (expiresAt && Date.now() > expiresAt) return 0
  }
  return listing.discountPercent
}

function getDiscountedPrice(listing) {
  const discount = getEffectiveDiscount(listing)
  if (discount === 0) return listing.price
  return listing.price * (1 - discount / 100)
}

function getProductStatus(listing) {
  if ((listing.manualStatus || 'Active') === 'Inactive') return 'Inactive'
  if (listing.stock === 0) return 'Out'
  if (listing.stock <= listing.reorderLevel) return 'Low'
  return 'Active'
}

function isDeactivatedListing(listing) {
  return (listing.manualStatus || 'Active') === 'Inactive'
}

function listingMatchesQuery(listing, query) {
  const searchLower = query.toLowerCase()
  return (
    listing.productName.toLowerCase().includes(searchLower) ||
    listing.brand.toLowerCase().includes(searchLower) ||
    String(listing.id).includes(searchLower)
  )
}

function sortProductListings(listings, sortBy) {
  return [...listings].sort((a, b) => {
    if (sortBy === 'name') return a.productName.localeCompare(b.productName)
    if (sortBy === 'date') return new Date(b.dateAdded).getTime() - new Date(a.dateAdded).getTime()
    if (sortBy === 'popularity') return (b.popularity ?? 0) - (a.popularity ?? 0)
    return 0
  })
}

function ProductListingCard({ listing, canManage, onOpen, onToggleStatus }) {
  const isActive = (listing.manualStatus || 'Active') === 'Active'

  return (
    <div
      onClick={() => onOpen(listing)}
      className="relative flex h-full cursor-pointer flex-col overflow-hidden rounded-lg border border-[#E5E7EB] bg-white transition-all hover:shadow-sm"
    >
      <div className="relative aspect-square shrink-0 overflow-hidden bg-[#F9FAFB]">
        <img
          src={getListingImageSrc(listing)}
          alt={listing.productName}
          className="w-full h-full object-contain p-12"
          onError={(e) => {
            if (!e.currentTarget.dataset.fallback) {
              e.currentTarget.dataset.fallback = 'true'
              e.currentTarget.src = LISTING_IMAGE_FALLBACK
            }
          }}
        />
        <div className="absolute top-2 left-2 flex flex-col gap-1">
          <span
            className={`text-[10px] font-semibold px-2 py-1 rounded-full ${
              getProductStatus(listing) === 'Active'
                ? 'bg-[#10B981] text-white'
                : getProductStatus(listing) === 'Inactive'
                  ? 'bg-[#6B7280] text-white'
                  : getProductStatus(listing) === 'Low'
                    ? 'bg-[#F59E0B] text-white'
                    : getProductStatus(listing) === 'Out'
                      ? 'bg-[#E20E28] text-white'
                      : 'bg-[#E5E7EB] text-[#102059]'
            }`}
          >
            {getProductStatus(listing)}
          </span>
          {listing.isBundle && (
            <span className="w-fit rounded-full bg-[#D3A218] px-2 py-1 text-[10px] font-semibold text-white">
              Bundle
            </span>
          )}
        </div>
      </div>
      <div className={`flex flex-1 flex-col p-3 ${canManage ? '!pb-16' : ''}`}>
        <h6 className="text-[#102059] mb-0.5 line-clamp-1 text-[12px]">{listing.productName}</h6>
        <p className="text-xs text-[#6B7280] mb-2">{listing.isBundle ? 'Bundle' : listing.brand}</p>
        <div className="flex flex-col gap-0.5 mb-2">
          {getEffectiveDiscount(listing) > 0 ? (
            <>
              <div className="flex items-center gap-2">
                <span className="font-bold text-[#E20E28] text-[12px]">₱{getDiscountedPrice(listing).toFixed(2)}</span>
                <span className="text-[9px] font-semibold bg-[#E20E28] text-white px-1.5 py-0.5 rounded">
                  -{getEffectiveDiscount(listing)}%
                </span>
              </div>
              <div className="flex items-baseline gap-1">
                <span className="text-[10px] text-[#6B7280] line-through">₱{listing.price.toFixed(2)}</span>
                <span className="text-[9px] text-[#6B7280]">/{listing.unit}</span>
              </div>
            </>
          ) : (
            <div className="flex items-baseline gap-1">
              <span className="font-bold text-[#102059] text-[12px]">₱{listing.price.toFixed(2)}</span>
              <span className="text-xs text-[#6B7280]">/{listing.unit}</span>
            </div>
          )}
        </div>
        <div className="flex items-center justify-between text-xs mb-1">
          <span className="text-[#6B7280]">Stock:</span>
          <span className="font-semibold text-[#102059]">{listing.stock}</span>
        </div>
        {listing.canRestock === false && (
          <p className="mb-2 text-[10px] font-semibold text-[#E20E28]">Catalog disabled — restock unavailable</p>
        )}
        <div className="flex items-center justify-between text-xs">
          <span className="text-[#6B7280]">Popularity:</span>
          <div className="flex items-center gap-1">
            <Heart className="w-3 h-3 text-[#102059]" />
            <span className="font-semibold text-[#102059]">{listing.popularity}</span>
          </div>
        </div>
        {canManage && (
          <button
            type="button"
            onClick={(e) => {
              e.stopPropagation()
              onToggleStatus(listing)
            }}
            className={`absolute bottom-3 left-3 right-3 text-xs font-semibold py-1.5 rounded-lg text-white transition-colors ${
              isActive ? 'bg-[#E20E28] hover:bg-[#C10D23]' : 'bg-[#00C950] hover:bg-[#00B548]'
            }`}
          >
            {isActive ? 'Deactivate' : 'Reactivate'}
          </button>
        )}
      </div>
    </div>
  )
}

const LISTING_STATUS_STYLES = {
  Active: 'bg-[#DCFCE7] text-[#166534]',
  Low: 'bg-[#FEE2E2] text-[#991B1B]',
  Out: 'bg-[#FEE2E2] text-[#991B1B]',
  Inactive: 'bg-[#F3F4F6] text-[#4B5563]',
}

const LISTING_EDIT_FIELDS = [
  { name: 'item_price', label: 'Price', step: '0.01', max: 99999999.99 },
  { name: 'item_quantity', label: 'Stock', step: '1', max: 2147483647 },
  { name: 'reorder_level', label: 'Reorder level', step: '1', max: 2147483647 },
]

function ProductListingTable({ listings, pageSize, canManage, onOpen, onSave, onToggleStatus }) {
  const [requestedPage, setRequestedPage] = useState(1)
  const [draft, setDraft] = useState(null)
  const [saving, setSaving] = useState(false)
  const [message, setMessage] = useState('')

  const startEditing = (listing) => {
    setMessage('')
    setDraft({
      id: listing.id,
      item_price: listing.price.toFixed(2),
      item_quantity: String(listing.stock),
      reorder_level: String(listing.reorderLevel),
    })
  }

  const save = (event, listing) => {
    event.preventDefault()
    if (saving) return

    const changes = Object.fromEntries(
      LISTING_EDIT_FIELDS.map(({ name }) => [name, draft[name]]),
    )
    setMessage('')
    setSaving(true)
    onSave(listing.id, { ...changes, inline_edit: true }, () => {
      setDraft(null)
      setMessage(`${listing.productName} saved.`)
    }, {
      onError: (errors) => setMessage(Object.values(errors).flat().join(' ')),
      onFinish: () => setSaving(false),
    })
  }

  const goToPage = (nextPage) => {
    setDraft(null)
    setMessage('')
    setRequestedPage(nextPage)
  }

  const pageCount = Math.ceil(listings.length / pageSize)
  const page = Math.min(requestedPage, pageCount)
  const start = (page - 1) * pageSize
  const end = Math.min(start + pageSize, listings.length)

  return (
    <>
      <div
        className="overflow-x-auto rounded-lg border border-[#E5E7EB]"
        tabIndex={0}
        role="region"
        aria-label="Product listing table"
      >
        <table className="w-full min-w-[760px] text-left text-sm text-[#102059]">
          <thead className="bg-[#F3F4F6] text-xs text-[#4B5563]">
            <tr>
              {['No.', 'Product image', 'Product name', 'Price', 'Stock', 'Reorder level', 'Status', 'Action'].map(
                (heading) => (
                  <th key={heading} scope="col" className="whitespace-nowrap px-3 py-3 font-semibold">
                    {heading}
                  </th>
                ),
              )}
            </tr>
          </thead>
          <tbody className="divide-y divide-[#E5E7EB]">
            {listings.slice(start, end).map((listing, index) => {
              const status = getProductStatus(listing)
              const isDeactivated = isDeactivatedListing(listing)
              const isDiscounted = getEffectiveDiscount(listing) > 0
              const editing = draft?.id === listing.id && canManage(listing)
              const formId = `listing-edit-${listing.id}`

              return (
                <tr key={listing.id} className="hover:bg-[#F9FAFB]">
                  <td className="px-3 py-2 text-xs text-[#6B7280]">{String(start + index + 1).padStart(2, '0')}</td>
                  <td className="px-3 py-2">
                    <img
                      src={getListingImageSrc(listing)}
                      alt=""
                      loading="lazy"
                      className="h-10 w-10 rounded-md bg-[#F3F4F6] object-contain"
                      onError={(event) => {
                        if (!event.currentTarget.dataset.fallback) {
                          event.currentTarget.dataset.fallback = 'true'
                          event.currentTarget.src = LISTING_IMAGE_FALLBACK
                        }
                      }}
                    />
                  </td>
                  <td className="px-3 py-2">
                    <button type="button" onClick={() => onOpen(listing)} className="text-left font-semibold hover:underline">
                      {listing.productName}
                    </button>
                    <div className="text-xs text-[#6B7280]">
                      {[listing.brand, listing.category, listing.unit].filter(Boolean).join(' \u2022 ')}
                    </div>
                  </td>
                  {editing ? (
                    LISTING_EDIT_FIELDS.map(({ name, label, step, max }) => (
                      <td key={name} className="px-3 py-2">
                        <div className="relative w-fit">
                          {name === 'item_price' && <span className="pointer-events-none absolute left-2 top-1/2 -translate-y-1/2" aria-hidden="true">?</span>}
                          <input
                            form={formId}
                            type="number"
                            inputMode={name === 'item_price' ? 'decimal' : 'numeric'}
                            aria-label={`${label} for ${listing.productName}`}
                            min="0"
                            max={name === 'item_quantity' && listing.canRestock === false ? listing.stock : max}
                            step={step}
                            required
                            disabled={saving}
                            value={draft[name]}
                            onChange={(event) => setDraft({ ...draft, [name]: event.target.value })}
                            className={`w-24 rounded-md border border-[#E5E7EB] py-1.5 pr-2 text-sm focus:ring-2 focus:ring-[#102059] ${name === 'item_price' ? 'pl-5' : 'pl-2'}`}
                          />
                        </div>
                      </td>
                    ))
                  ) : (
                    <>
                      <td className="whitespace-nowrap px-3 py-2">
                        {isDiscounted && (
                          <span className="block font-semibold text-[#B91C1C]">₱{getDiscountedPrice(listing).toFixed(2)}</span>
                        )}
                        <span className={isDiscounted ? 'text-xs text-[#6B7280] line-through' : undefined}>
                        ₱{listing.price.toFixed(2)}
                        </span>
                      </td>
                      <td className="px-3 py-2">{listing.stock}</td>
                      <td className="px-3 py-2">{listing.reorderLevel}</td>
                    </>
                  )}
                  <td className="px-3 py-2">
                    <span className={`inline-block rounded-full px-2.5 py-1 text-xs font-semibold ${LISTING_STATUS_STYLES[status]}`}>
                      {status}
                    </span>
                  </td>
                  <td className="px-3 py-2">
                    {canManage(listing) && (
                      <div className="flex items-center gap-2">
                        {editing ? (
                          <form id={formId} onSubmit={(event) => save(event, listing)} className="relative">
                            <button
                              type="submit"
                              disabled={saving}
                              aria-label={`Save changes to ${listing.productName}`}
                              className="rounded bg-[#102059] px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-[#244693] disabled:opacity-60"
                            >
                              {saving ? 'Saving?' : 'Save'}
                            </button>
                            {!saving && (
                              <button
                                type="button"
                                onClick={() => {
                                  setDraft(null)
                                  setMessage('')
                                }}
                                className="absolute left-0 top-full mt-0.5 text-[10px] text-[#4B5563] hover:underline"
                              >
                                Cancel
                              </button>
                            )}
                          </form>
                        ) : (
                          <button
                            type="button"
                            disabled={saving}
                            onClick={() => startEditing(listing)}
                            aria-label={`Edit ${listing.productName}`}
                            className="rounded bg-[#102059] px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-[#244693] disabled:opacity-60"
                          >
                            Edit
                          </button>
                        )}
                        <button
                          type="button"
                          disabled={saving}
                          onClick={() => {
                            if (editing) setDraft(null)
                            onToggleStatus(listing)
                          }}
                          aria-label={`${isDeactivated ? 'Reactivate' : 'Deactivate'} ${listing.productName}`}
                          className={`rounded px-2.5 py-1.5 text-xs font-semibold text-white ${
                            isDeactivated ? 'bg-[#166534] hover:bg-[#14532D]' : 'bg-[#DC2626] hover:bg-[#B91C1C]'
                          }`}
                        >
                          {isDeactivated ? 'Reactivate' : 'Deactivate'}
                        </button>
                      </div>
                    )}
                  </td>
                </tr>
              )
            })}
          </tbody>
        </table>
      </div>
      {message && <p role="status" className="mt-2 text-sm text-[#102059]">{message}</p>}
      <div className="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[#E5E7EB] px-3 py-2 text-xs text-[#102059]">
        <p aria-live="polite">Showing {start + 1}?{end} of {listings.length} products</p>
        <div className="flex items-center gap-3">
          <button type="button" disabled={saving || page === 1} onClick={() => goToPage(page - 1)} className="hover:underline disabled:text-[#6B7280] disabled:no-underline">
            Previous
          </button>
          <span>Page {page} of {pageCount}</span>
          <button type="button" disabled={saving || page === pageCount} onClick={() => goToPage(page + 1)} className="hover:underline disabled:text-[#6B7280] disabled:no-underline">
            Next
          </button>
        </div>
      </div>
    </>
  )
}

const BUNDLE_CONTAINING_PREFIX = 'Bundle containing: '

function parseBundleProductNames(description) {
  if (!description || !description.startsWith(BUNDLE_CONTAINING_PREFIX)) return []
  return description
    .slice(BUNDLE_CONTAINING_PREFIX.length)
    .split(',')
    .map((name) => name.trim())
    .filter(Boolean)
}

function resolveBundleIncludedProducts(description, catalog) {
  const names = parseBundleProductNames(description)
  if (names.length === 0) return []

  const byName = new Map(
    catalog.map((entry) => [
      String(entry.product_name || '').toLowerCase(),
      mapCatalogToRegisteredProduct(entry),
    ])
  )

  return names.map((name) => {
    const matched = byName.get(name.toLowerCase())
    if (matched) return matched
    return {
      id: `bundle-product-${name}`,
      productName: name,
      brand: '',
      category: '',
      image: PLACEHOLDER_PRODUCT_IMAGE,
    }
  })
}

function isProductFlashMessage(message) {
  const lower = (message || '').toLowerCase()
  return (
    lower.includes('listing') ||
    lower.includes('bundle') ||
    (lower.includes('product') && !lower.includes('vendor'))
  )
}

function isVendorFlashMessage(message) {
  const lower = (message || '').toLowerCase()
  return (
    lower.includes('vendor') ||
    lower.includes('reassigned') ||
    lower.includes('has been added to')
  )
}

function getProductSuccessTitle(message) {
  const lower = (message || '').toLowerCase()
  if (lower.includes('bundle')) return 'Bundle Created Successfully'
  if (lower.includes('added')) return 'Product Added Successfully'
  return 'Listing Updated Successfully'
}

function newOptionRows(options = []) {
  return options.map(({ id }) => ({
    catalog_option_id: id, price: '', stock_quantity: '', reorder_level: '',
  }))
}

function showListingErrors(errors) {
  window.alert(['Please correct the product details before saving.', ...Object.values(errors).flat()].join('\n'))
}

function listingPayload(data, hasOptions) {
  if (!hasOptions) {
    return { item_price: data.price, item_quantity: data.stock, reorder_level: data.reorderLevel }
  }

  const options = data.options ?? []
  return {
    item_price: options[0]?.price || 0,
    item_quantity: 0,
    reorder_level: 0,
    stock_method: data.stockMethod ?? 'separate',
    shared_stock_quantity: data.sharedStock ?? '',
    shared_reorder_level: data.sharedReorder ?? '',
    listing_options: options.map(({ catalog_option_id, price, stock_quantity, reorder_level }) => ({
      catalog_option_id, price, stock_quantity, reorder_level,
    })),
  }
}

function SellingOptionDetails({ listing }) {
  const shared = listing.stockMethod === 'shared'
  const currency = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' })

  function inventory(stock, reorder, unit = '') {
    const format = value => value == null ? 'Not set' : [Number(value).toLocaleString('en-PH', { maximumFractionDigits: 4 }), unit].join(' ').trim()
    return (
      <>
        <div>
          <dt className="text-xs text-gray-500">Stock quantity</dt>
          <dd className="m-0 font-semibold">
            {format(stock)}
            {stock != null && reorder != null && Number(stock) <= Number(reorder) && (
              <span className="ml-2 inline-block rounded bg-red-50 px-2 py-0.5 text-xs text-red-700">Low stock</span>
            )}
          </dd>
        </div>
        <div>
          <dt className="text-xs text-gray-500">Reorder level</dt>
          <dd className="m-0 font-semibold">{format(reorder)}</dd>
        </div>
      </>
    )
  }

  return (
    <section className="space-y-3 text-sm text-[#102059]">
      <h3 className="text-xs font-semibold uppercase tracking-wider">Selling options</h3>
      {listing.options.map(option => (
        <div key={option.id} className="rounded-lg border border-[#E5E7EB] p-4">
          <div className="font-semibold">{option.catalog_option?.label || 'Selling option'}</div>
          <dl className="mb-0 mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div>
              <dt className="text-xs text-gray-500">Price</dt>
              <dd className="m-0 font-semibold">{currency.format(option.price)}</dd>
            </div>
            {!shared && inventory(option.stock_quantity, option.reorder_level)}
          </dl>
        </div>
      ))}
      {shared && (
        <div className="rounded-lg bg-[#F9FAFB] p-4">
          <div className="font-semibold">Shared stock</div>
          <dl className="mb-0 mt-3 grid grid-cols-2 gap-3">
            {inventory(listing.sharedStock, listing.sharedReorder, listing.sharedUnit)}
          </dl>
        </div>
      )}
    </section>
  )
}

function ListingOptionsFields({ options, data, setData }) {
  const selected = data.options ?? []
  const method = data.stockMethod ?? 'separate'
  const unit = options.find(option => option.id === selected[0]?.catalog_option_id)?.amount_unit

  function field(label, value, onChange, step, required = true) {
    return (
      <label className="grid min-w-0 gap-1 text-xs font-semibold text-[#102059]">
        {label}
        <input className="w-full min-w-0 rounded-lg border border-[#E5E7EB] p-2 text-sm font-normal" type="number" min="0" step={step}
          required={required} value={value ?? ''} onChange={event => onChange(event.target.value)} />
      </label>
    )
  }

  return (
    <fieldset className="grid gap-3 rounded-lg border p-4">
      <legend className="px-2 font-semibold">Options, Pricing, and Stock</legend>
      <div className="mb-2">
        <label className="w-full">
          <span className="mb-2 block text-sm font-semibold text-[#102059]">Stock method</span>
          <select
            className="block w-full rounded-lg border border-[#D1D5DB] bg-white py-2.5 pl-3 pr-10 text-sm font-normal text-[#102059] focus:outline-none focus:ring-2 focus:ring-[#102059]"
            value={method}
            onChange={event => setData({ ...data, stockMethod: event.target.value })}
          >
            <option value="separate">Separate stock per option</option>
            <option value="shared">Shared stock</option>
          </select>
        </label>
        <p className="mb-0 mt-2 text-xs leading-5 text-gray-600">
          {method === 'separate'
            ? 'Each selling option has its own stock quantity and reorder level.'
            : 'All selling options draw from the same stock and share one reorder level.'}
        </p>
      </div>
      {method === 'shared' && (
        <div className="grid gap-2 sm:grid-cols-2">
          {field(unit ? 'Shared stock (' + unit + ')' : 'Shared stock', data.sharedStock,
            value => setData({ ...data, sharedStock: value }), '0.0001')}
          {field('Shared reorder level', data.sharedReorder,
            value => setData({ ...data, sharedReorder: value }), '0.0001', false)}
        </div>
      )}
      {options.map(option => {
        const amount = Number(option.amount_per_purchase)
        const packedWeight = Number(option.delivery_weight_kg)
        const quantity = [amount, option.amount_unit].join(' ')
        const details = [
          !option.label.toLowerCase().includes(quantity.toLowerCase()) && quantity + ' per purchase',
          packedWeight > 0 && (option.amount_unit !== 'kg' || packedWeight !== amount) && packedWeight + ' kg packed',
        ].filter(Boolean)
        const row = selected.find(entry => String(entry.catalog_option_id) === String(option.id))
        const change = (key, value) => setData({
          ...data, options: selected.map(entry => entry === row ? { ...entry, [key]: value } : entry),
        })
        return (
          <div key={option.id} className="rounded-lg border border-[#E5E7EB] p-3">
            <label className="flex cursor-pointer items-center gap-2 text-sm font-semibold">
              <input className="mr-2" type="checkbox" checked={Boolean(row)} onChange={event => setData({
                ...data, options: event.target.checked
                  ? [...selected, ...newOptionRows([option])]
                  : selected.filter(entry => entry !== row),
              })} />
              <span>Offer {option.label}</span>
            </label>
            {details.length > 0 && (
              <p className="mt-1 text-xs text-gray-500">{details.join(' \u00b7 ')}</p>
            )}
            {row && <div className="mt-2 grid gap-2 sm:grid-cols-3">
              {field('Price (₱)', row.price, value => change('price', value), '0.01')}
              {method === 'separate' && field('Stock quantity', row.stock_quantity, value => change('stock_quantity', value), '1')}
              {method === 'separate' && field('Reorder level', row.reorder_level, value => change('reorder_level', value), '1', false)}
            </div>}
          </div>
        )
      })}
    </fieldset>
  )
}

export default function AgrivetStoreInformation({
  auth,
  agrivet,
  shop,
  vendors = [],
  reassignableVendors = [],
  reviews = [],
  products = [],
  product_catalog = [],
  orders = [],
  deliveryMethods = [],
  preparingItemStatusId = null,
  storeInsights = null,
  zones = [],
  mapShops = [],
  flash,
}) {
  const isOwnerManager = auth?.user?.user_type === 'owner_manager'
  const isVendor = auth?.user?.user_type === 'vendor'
  useOrderUpdates([isVendor && shop?.id && 'shop.' + shop.id])
  useEffect(() => {
    if (!shop?.id || (!isVendor && !isOwnerManager)) return
    const refreshListings = () => scheduleMessagingReload(['products', 'product_catalog'])
    return subscribePrivate('shop.' + shop.id, { '.listings.changed': refreshListings }, refreshListings)
  }, [shop?.id, isVendor, isOwnerManager])
  const agrivetInactive = String(agrivet?.status || '').toLowerCase() === 'inactive'
  const canManageStoreStatus = !isVendor && !agrivetInactive
  const visibleTabs = isVendor ? vendorTabOrder : tabOrder
  const vendorOrdersApiBasePath = shop?.id ? `/dashboard/vendor/stores/${shop.id}/orders` : ''

  const zonesForMap = useMemo(
    () =>
      (zones || []).filter(
        (z) => z.boundary && Array.isArray(z.boundary) && z.boundary.length >= 3,
      ),
    [zones],
  )

  const shopsForMap = useMemo(
    () =>
      (mapShops || []).filter((s) => {
        const lat = Number(s.shop_lat ?? s.latitude)
        const lng = Number(s.shop_long ?? s.longitude)
        return !Number.isNaN(lat) && !Number.isNaN(lng)
      }),
    [mapShops],
  )

  const getBaseRoute = () => {
    if (isOwnerManager) return '/dashboard/owner-manager'
    if (isVendor) return '/dashboard/vendor'
    return auth?.user?.user_type === 'admin' ? '/dashboard/admin/agrivets' : '/dashboard/super-admin/agrivets'
  }

  const PageLayout = isVendor
    ? VendorKlasmeytLayout
    : isOwnerManager
      ? OwnerManagerKlasmeytLayout
      : SuperAdminOrAdminLayout

  const shopBasePath = shop
    ? isOwnerManager
      ? `${getBaseRoute()}/stores/${shop.id}`
      : `${getBaseRoute()}/${agrivet?.id}/shops/${shop.id}`
    : ''

  const backRoute = isOwnerManager
    ? `${getBaseRoute()}/stores`
    : `${getBaseRoute()}/${agrivet?.id}/shops`
  const vendorsRoute = isOwnerManager
    ? shopBasePath
    : `${getBaseRoute()}/${agrivet?.id}/shops/${shop?.id}/vendors`
  const usersPrefix =
    auth?.user?.user_type === 'admin' ? '/dashboard/admin' : '/dashboard/super-admin'
  const vendorRegistrationRoute = isOwnerManager
    ? `/dashboard/owner-manager/vendor-registration?agrivet_id=${agrivet?.id}&shop_id=${shop?.id}`
    : `${usersPrefix}/users/vendor-registration?agrivet_id=${agrivet?.id}&shop_id=${shop?.id}`

  const reassignVendorRoute = (vendorId) => (
    isOwnerManager
      ? `${getBaseRoute()}/stores/${shop?.id}/vendors/${vendorId}/reassign`
      : `${getBaseRoute()}/${agrivet?.id}/shops/${shop?.id}/vendors/${vendorId}/reassign`
  )

  const vendorStatusRoute = (vendorId) => (
    isOwnerManager
      ? `${getBaseRoute()}/stores/${shop?.id}/vendors/${vendorId}/status`
      : `${getBaseRoute()}/${agrivet?.id}/shops/${shop?.id}/vendors/${vendorId}/status`
  )

  const isVendorAssignmentActive = (vendor) =>
    !agrivetInactive && (vendor?.pivot?.status || vendor?.status) === 'active'

  // Build a "store" object that matches the template fields/shape as closely as possible.
  const store = useMemo(() => {
    if (!shop) return null
    const lat = shop.shop_lat != null ? Number(shop.shop_lat) : null
    const lng = shop.shop_long != null ? Number(shop.shop_long) : null
    const { street, barangay } = parseShopAddress(shop.shop_address)
    return {
      id: shop.id,
      storeName: shop.shop_name,
      status: !agrivetInactive && shop.shop_status === 'active' ? 'Active' : 'Inactive',
      street,
      barangay,
      city: shop.shop_city || '',
      province: shop.shop_province || '',
      zipCode: shop.shop_postal_code || '',
      latitude: Number.isFinite(lat) ? lat : 13.7565,
      longitude: Number.isFinite(lng) ? lng : 121.0583,
      operatingDays: shop.operating_days || '—',
      operatingHours: shop.operating_hours || '—',
      halfDay: formatHalfDaySchedule(shop.half_day_schedule),
      contactNumber: shop.contact_number || '',
      coverPhoto: storageUrl(shop.logo_url),
      profilePhoto: storageUrl(agrivet?.logo_url),
    }
  }, [shop, agrivet, agrivetInactive])

  const listingViewCookie = `agrivet_listing_view_${auth?.user?.id ?? 'guest'}`
  const [listingView, setListingView] = useState(() => {
    if (typeof document === 'undefined') return 'grid'

    return document.cookie.split(';').some((cookie) => cookie.trim() === `${listingViewCookie}=list`)
      ? 'list'
      : 'grid'
  })

  const changeListingView = (view) => {
    setListingView(view)
    const secure = window.location.protocol === 'https:' ? '; Secure' : ''
    document.cookie = `${listingViewCookie}=${view}; Path=/dashboard; Max-Age=31536000; SameSite=Lax${secure}`
  }
  const [listingPageSize, setListingPageSize] = useState(10)
  const storeTabCookie = isOwnerManager || isVendor
    ? 'agrivet_store_tab_' + auth.user.id
    : null
  const [activeTab, setActiveTab] = useState(() => {
    if (typeof window !== 'undefined') {
      const tab = new URLSearchParams(window.location.search).get('tab')
      if (tab && visibleTabs.includes(tab)) return tab

      if (storeTabCookie) {
        const savedTab = visibleTabs.find((candidate) =>
          document.cookie.split(';').some(
            (cookie) => cookie.trim() === storeTabCookie + '=' + candidate,
          ),
        )
        if (savedTab) return savedTab
      }
    }
    return 'about'
  })
  const [direction, setDirection] = useState(1)
  const [insightsPeriod, setInsightsPeriod] = useState(() => initialInsightsPeriod(storeInsights))

  const periodInsights = useMemo(
    () => getPeriodInsights(storeInsights, insightsPeriod),
    [storeInsights, insightsPeriod],
  )

  const [starFilter, setStarFilter] = useState(null)
  const averageRating = parseFloat(shop?.average_rating || 0)

  const filteredReviews = useMemo(() => {
    if (!starFilter) return reviews
    return reviews.filter((r) => r.rating === starFilter)
  }, [reviews, starFilter])

  // Left / right column height sync (template behavior)
  const leftColumnRef = useRef(null)
  const [leftColumnHeight, setLeftColumnHeight] = useState(0)
  useEffect(() => {
    if (leftColumnRef.current) setLeftColumnHeight(leftColumnRef.current.offsetHeight)
  }, [store, activeTab])

  // Success banner (template parity)
  const [showSuccessMessage, setShowSuccessMessage] = useState(false)
  const [successMessageType, setSuccessMessageType] = useState('storeEdit')
  const [successVendorName, setSuccessVendorName] = useState('')

  const showSuccess = (type, name) => {
    setSuccessMessageType(type)
    setSuccessVendorName(name)
    setShowSuccessMessage(true)
    setTimeout(() => setShowSuccessMessage(false), 5000)
  }

  useEffect(() => {
    if (!flash?.success && !flash?.error) return

    const message = flash.success || flash.error || ''
    const lower = message.toLowerCase()

    if (isVendor && visibleTabs.includes('orders') && lower.includes('order')) {
      setActiveTab('orders')
    } else if (isProductFlashMessage(message) && visibleTabs.includes('products')) {
      setActiveTab('products')
    } else if (isVendorFlashMessage(message) && visibleTabs.includes('vendors')) {
      setActiveTab('vendors')
    }

    if (flash?.success) {
      if (lower.includes('reassigned')) {
        const vendorName = flash.success.split(' has been reassigned')[0]?.trim() || flash.success
        showSuccess('reassign', vendorName)
      } else if (isProductFlashMessage(flash.success)) {
        if (!lower.includes('bundle')) {
          showSuccess('product', flash.success)
        }
      } else if (isVendorFlashMessage(flash.success)) {
        if (lower.includes('is now active') || lower.includes('is now inactive')) {
          const vendorName = flash.success.replace(/^Vendor\s+/i, '').split(/ is now /i)[0]?.trim() || flash.success
          showSuccess('vendorStatus', vendorName)
        } else if (lower.includes('updated') || lower.includes('removed')) {
          showSuccess('edit', flash.success)
        } else {
          showSuccess('add', flash.success)
        }
      } else if (lower.includes('logo') || lower.includes('banner')) {
        showSuccess('branding', flash.success)
      } else if (lower.includes('reactivated') || lower.includes('deactivated')) {
        showSuccess('status', store.storeName)
      } else if (lower.includes('cover photo') || lower.includes('shop updated') || lower.includes('business permit')) {
        showSuccess('storeEdit', store.storeName)
      }
    }
  }, [flash?.success])

  // Edit Store Information modal state
  const [showEditStoreModal, setShowEditStoreModal] = useState(false)
  const [scheduleError, setScheduleError] = useState('')
  const [showEditStoreConfirmModal, setShowEditStoreConfirmModal] = useState(false)
  const [showStoreStatusConfirmModal, setShowStoreStatusConfirmModal] = useState(false)
  const [isUpdatingStoreStatus, setIsUpdatingStoreStatus] = useState(false)
  const [editStoreData, setEditStoreData] = useState(() => {
    if (!shop) {
      return {
        storeName: '',
        street: '',
        barangay: '',
        city: '',
        province: '',
        zipCode: '',
        operatingDays: [],
        openingTime: '',
        closingTime: '',
        halfDay: '',
        halfDayOpening: '',
        halfDayClosing: '',
        contactNumber: '',
        shopLat: '',
        shopLong: '',
      }
    }
    const { street, barangay } = parseShopAddress(shop?.shop_address)
    return {
      storeName: shop.shop_name || '',
      street,
      barangay,
      city: shop.shop_city || '',
      province: shop.shop_province || '',
      zipCode: shop.shop_postal_code || '',
      ...scheduleFieldsFromShop(shop),
      contactNumber: shop.contact_number || '',
      shopLat: shop.shop_lat != null && shop.shop_lat !== '' ? String(shop.shop_lat) : '',
      shopLong: shop.shop_long != null && shop.shop_long !== '' ? String(shop.shop_long) : '',
    }
  })

  // Cover photo modal state
  const [showEditCoverPhotoModal, setShowEditCoverPhotoModal] = useState(false)
  const [showBrandingModal, setShowBrandingModal] = useState(false)
  const [coverPhotoPreview, setCoverPhotoPreview] = useState(null)
  const [coverPhotoFile, setCoverPhotoFile] = useState(null)
  const [showCoverPhotoConfirmModal, setShowCoverPhotoConfirmModal] = useState(false)

  // Vendors UI state
  const [showReassignModal, setShowReassignModal] = useState(false)
  const [reassignSearchQuery, setReassignSearchQuery] = useState('')
  const [reassigningVendorId, setReassigningVendorId] = useState(null)
  const [showVendorStatusConfirmModal, setShowVendorStatusConfirmModal] = useState(false)
  const [vendorToToggle, setVendorToToggle] = useState(null)
  const [isUpdatingVendorStatus, setIsUpdatingVendorStatus] = useState(false)
  const [showRemoveVendorConfirmModal, setShowRemoveVendorConfirmModal] = useState(false)
  const [vendorToRemove, setVendorToRemove] = useState(null)

  const handleTabChange = (newTab) => {
    const currentIndex = visibleTabs.indexOf(activeTab)
    const newIndex = visibleTabs.indexOf(newTab)
    setDirection(newIndex > currentIndex ? 1 : -1)
    setActiveTab(newTab)

    if (storeTabCookie && visibleTabs.includes(newTab)) {
      const secure = window.location.protocol === 'https:' ? '; Secure' : ''
      document.cookie = storeTabCookie + '=' + newTab + '; Path=/dashboard; Max-Age=31536000; SameSite=Lax' + secure
    }
  }

  const openRemoveVendor = (v) => {
    setVendorToRemove(v)
    setShowRemoveVendorConfirmModal(true)
  }

  const confirmRemoveVendor = () => {
    // This page is reference parity; actual removal is implemented on `AgrivetVendors`.
    setShowRemoveVendorConfirmModal(false)
    if (vendorToRemove) showSuccess('edit', vendorDisplayName(vendorToRemove))
    setVendorToRemove(null)
  }

  const openStatusConfirm = (v) => {
    setVendorToToggle(v)
    setShowVendorStatusConfirmModal(true)
  }

  const confirmStatusChange = () => {
    if (!vendorToToggle || isUpdatingVendorStatus) return
    setIsUpdatingVendorStatus(true)
    router.patch(vendorStatusRoute(vendorToToggle.id), {}, {
      preserveScroll: true,
      onSuccess: () => {
        setShowVendorStatusConfirmModal(false)
        setVendorToToggle(null)
      },
      onFinish: () => setIsUpdatingVendorStatus(false),
    })
  }

  const cancelStatusChange = () => {
    setShowVendorStatusConfirmModal(false)
    setVendorToToggle(null)
  }

  const closeReassignModal = () => {
    setShowReassignModal(false)
    setReassignSearchQuery('')
    setReassigningVendorId(null)
  }

  const filteredReassignableVendors = useMemo(() => {
    const query = reassignSearchQuery.trim().toLowerCase()
    if (!query) return reassignableVendors

    return reassignableVendors.filter((v) => {
      const name = vendorDisplayName(v).toLowerCase()
      const email = (v.email || '').toLowerCase()
      const shopName = (v.shop_name || '').toLowerCase()
      return name.includes(query) || email.includes(query) || shopName.includes(query)
    })
  }, [reassignableVendors, reassignSearchQuery])

  const handleReassignVendor = (vendor) => {
    setReassigningVendorId(vendor.id)
    router.post(
      reassignVendorRoute(vendor.id),
      { from_shop_id: vendor.shop_id },
      {
        preserveScroll: true,
        onSuccess: () => closeReassignModal(),
        onFinish: () => setReassigningVendorId(null),
      },
    )
  }

  const openEditStoreModal = () => {
    if (shop) {
      const { street, barangay } = parseShopAddress(shop.shop_address)
      setScheduleError('')
      setEditStoreData({
        storeName: shop.shop_name || '',
        street,
        barangay,
        city: shop.shop_city || '',
        province: shop.shop_province || '',
        zipCode: shop.shop_postal_code || '',
        ...scheduleFieldsFromShop(shop),
        contactNumber: shop.contact_number || '',
        shopLat: shop.shop_lat != null && shop.shop_lat !== '' ? String(shop.shop_lat) : '',
        shopLong: shop.shop_long != null && shop.shop_long !== '' ? String(shop.shop_long) : '',
      })
    }
    setShowEditStoreModal(true)
  }

  const handleSaveStoreInfo = () => {
    const message = halfDayError({
      day: editStoreData.halfDay,
      opening: editStoreData.halfDayOpening,
      closing: editStoreData.halfDayClosing,
      operatingDays: editStoreData.operatingDays,
    })
    if (message) {
      setScheduleError(message)
      return
    }
    setScheduleError('')
    setShowEditStoreConfirmModal(true)
  }

  const openStoreStatusConfirm = () => {
    if (!canManageStoreStatus || isUpdatingStoreStatus) return
    setShowStoreStatusConfirmModal(true)
  }

  const confirmStoreStatusChange = () => {
    if (!shopBasePath || isUpdatingStoreStatus) return
    setIsUpdatingStoreStatus(true)
    const options = {
      preserveScroll: true,
      onFinish: () => setIsUpdatingStoreStatus(false),
      onSuccess: () => setShowStoreStatusConfirmModal(false),
    }
    if (store?.status === 'Active') {
      router.delete(shopBasePath, options)
    } else {
      router.post(`${shopBasePath}/reactivate`, {}, options)
    }
  }

  const handleConfirmSaveStoreInfo = () => {
    const updateUrl = shopBasePath
    router.put(updateUrl, {
      shop_name: editStoreData.storeName,
      shop_address: formatShopAddress(editStoreData.street, editStoreData.barangay),
      shop_city: editStoreData.city,
      shop_province: editStoreData.province,
      shop_postal_code: editStoreData.zipCode,
      operating_days: formatOperatingDays(editStoreData.operatingDays),
      operating_hours: formatOperatingHours(editStoreData.openingTime, editStoreData.closingTime),
      half_day: editStoreData.halfDay,
      half_day_opening: editStoreData.halfDayOpening,
      half_day_closing: editStoreData.halfDayClosing,
      contact_number: editStoreData.contactNumber,
      shop_lat: editStoreData.shopLat || null,
      shop_long: editStoreData.shopLong || null,
    }, {
      preserveScroll: true,
      preserveState: true,
      onSuccess: () => {
        setShowEditStoreConfirmModal(false)
        setShowEditStoreModal(false)
        showSuccess('storeEdit', editStoreData.storeName)
      },
      onError: (errors) => {
        setShowEditStoreConfirmModal(false)
        setScheduleError(errors.half_day || errors.half_day_opening || errors.half_day_closing || '')
      },
    })
  }

  const handleCoverPhotoUpload = (e) => {
    const file = e.target.files?.[0]
    if (file) {
      setCoverPhotoFile(file)
      const reader = new FileReader()
      reader.onloadend = () => setCoverPhotoPreview(reader.result)
      reader.readAsDataURL(file)
    }
  }

  const handleSaveCoverPhoto = () => {
    if (!coverPhotoFile) return
    setShowCoverPhotoConfirmModal(true)
  }

  const handleConfirmSaveCoverPhoto = () => {
    const coverPhotoUrl = `${shopBasePath}/cover-photo`
    router.post(coverPhotoUrl, { cover_photo: coverPhotoFile }, {
      preserveScroll: true,
      preserveState: true,
      onSuccess: () => {
        setShowCoverPhotoConfirmModal(false)
        setShowEditCoverPhotoModal(false)
        setCoverPhotoPreview(null)
        setCoverPhotoFile(null)
        showSuccess('storeEdit', store.storeName)
      },
      onError: () => {
        setShowCoverPhotoConfirmModal(false)
      },
    })
  }

  const isAdmin = auth?.user?.user_type === 'admin'
  const isSuperAdmin = auth?.user?.user_type === 'super_admin'
  const canAddListings = !isAdmin && !isSuperAdmin

  const [showAddProductModal, setShowAddProductModal] = useState(false)
  const [showCreateBundleModal, setShowCreateBundleModal] = useState(false)
  const [showBundleSuccessModal, setShowBundleSuccessModal] = useState(false)
  const [showProductDetailModal, setShowProductDetailModal] = useState(false)
  const [selectedListingDetail, setSelectedListingDetail] = useState(null)
  const [isEditingListing, setIsEditingListing] = useState(false)
  const [editListingFormData, setEditListingFormData] = useState({
    price: '',
    stock: '',
    reorderLevel: '',
  })
  const [showDiscountModal, setShowDiscountModal] = useState(false)
  const [discountFormData, setDiscountFormData] = useState({
    discountPercent: '',
    discountType: 'manual',
    expirationHours: '',
  })
  const [selectedCatalogProduct, setSelectedCatalogProduct] = useState(null)
  const [listingFormData, setListingFormData] = useState({
    price: '',
    stock: '',
    discount: '',
    reorderLevel: '',
  })
  const [bundleFormData, setBundleFormData] = useState({
    bundleName: '',
    bundlePrice: '',
    bundleStock: '',
    bundleReorderLevel: '',
    selectedProducts: [],
    bundleDescription: '',
  })
  const [productAddSearchQuery, setProductAddSearchQuery] = useState('')
  const [showProductAddSuggestions, setShowProductAddSuggestions] = useState(false)

  const registeredProducts = useMemo(
    () => product_catalog.map(mapCatalogToRegisteredProduct),
    [product_catalog]
  )

  const filteredCatalogProducts = useMemo(() => {
    if (!productAddSearchQuery.trim()) return registeredProducts
    return registeredProducts.filter((p) => catalogProductMatchesSearch(p, productAddSearchQuery))
  }, [registeredProducts, productAddSearchQuery])

  const storeListingUrl = useMemo(() => {
    if (!shop?.id) return null
    if (isOwnerManager) return `${getBaseRoute()}/stores/${shop.id}/listings`
    if (isVendor) return '/dashboard/vendor/shop-listings'
    return null
  }, [shop?.id, isOwnerManager, isVendor])

  const storeBundleUrl = useMemo(() => {
    if (!shop?.id) return null
    if (isOwnerManager) return `${getBaseRoute()}/stores/${shop.id}/bundles`
    if (isVendor) return '/dashboard/vendor/shop-bundles'
    return null
  }, [shop?.id, isOwnerManager, isVendor])

  const getListingItemUpdateUrl = (itemId) => {
    if (!shop?.id || !itemId) return null
    if (isOwnerManager) return `${getBaseRoute()}/stores/${shop.id}/listings/${itemId}`
    if (isVendor) return `/dashboard/vendor/shop-listings/${itemId}`
    return null
  }

  const closeAddProductModal = () => {
    setShowAddProductModal(false)
    setSelectedCatalogProduct(null)
    setListingFormData({ price: '', stock: '', discount: '', reorderLevel: '' })
    setProductAddSearchQuery('')
    setShowProductAddSuggestions(false)
  }

  const selectListingProduct = product => {
    setSelectedCatalogProduct(product)
    setListingFormData({ price: '', stock: '', discount: '', reorderLevel: '', options: newOptionRows(product.selling_options) })
  }

  const hasCatalogOptions = Boolean(selectedCatalogProduct?.selling_options?.length)
  const handleSaveListing = (event) => {
    event.preventDefault()
    if (!selectedCatalogProduct || !storeListingUrl) return
    if (hasCatalogOptions && !listingFormData.options?.length) {
      return window.alert('Select at least one selling option.')
    }

    router.post(
      storeListingUrl,
      {
        product_catalog_id: selectedCatalogProduct.id,
        ...listingPayload(listingFormData, hasCatalogOptions),
      },
      {
        preserveScroll: true,
        onError: showListingErrors,
        onSuccess: () => {
          closeAddProductModal()
          showSuccess('storeEdit', selectedCatalogProduct.productName)
        },
      }
    )
  }

  const updateListingItem = (listingId, payload, onSuccess, visitOptions = {}) => {
    const url = getListingItemUpdateUrl(listingId)
    if (!url) return
    router.put(url, payload, {
      ...visitOptions,
      preserveScroll: true,
      onSuccess,
    })
  }

  const handleProductStatusToggle = (listing) => {
    const currentManualStatus = listing.manualStatus || 'Active'
    const nextStatus = currentManualStatus === 'Active' ? 'Inactive' : 'Active'
    updateListingItem(listing.id, {
      item_status: nextStatus === 'Active' ? 'active' : 'inactive',
    })
  }

  const handleOpenProductDetail = (listing) => {
    setSelectedListingDetail(listing)
    setEditListingFormData({
      price: listing.price.toString(),
      stock: listing.stock.toString(),
      reorderLevel: listing.reorderLevel.toString(),
      stockMethod: listing.stockMethod,
      sharedStock: listing.sharedStock,
      sharedReorder: listing.sharedReorder,
      options: !listing.options.length ? newOptionRows(catalogOptionsFor(listing)) : listing.options.filter(option => option.catalog_option?.is_active).map(option => ({
        ...option, catalog_option_id: option.product_catalog_selling_option_id,
      })),
    })
    setIsEditingListing(false)
    setShowProductDetailModal(true)
  }

  const catalogOptionsFor = listing => listing?.isBundle ? [] :
    registeredProducts.find(product => String(product.id) === String(listing?.productCatalogId))?.selling_options ?? []
  const editCatalogOptions = catalogOptionsFor(selectedListingDetail)
  const handleSaveListingEdit = (event) => {
    event.preventDefault()
    if (!selectedListingDetail) return
    if (editCatalogOptions.length && !editListingFormData.options?.length) {
      return window.alert('Select at least one selling option.')
    }

    const nextStock = Number(editListingFormData.stock)
    if (
      !editCatalogOptions.length &&
      selectedListingDetail.canRestock === false &&
      nextStock > Number(selectedListingDetail.stock)
    ) {
      return window.alert('This product is disabled in the catalog and cannot be restocked.')
    }

    updateListingItem(
      selectedListingDetail.id,
      {
        ...listingPayload(editListingFormData, Boolean(editCatalogOptions.length)),
      },
      () => {
        setIsEditingListing(false)
        setShowProductDetailModal(false)
        setSelectedListingDetail(null)
      },
      { onError: showListingErrors }
    )
  }

  const handleApplyDiscount = () => {
    if (!selectedListingDetail) return

    const discountPercent = discountFormData.discountPercent
      ? parseFloat(discountFormData.discountPercent)
      : 0

    const payload =
      discountPercent > 0
        ? {
            discount_percent: discountPercent,
            discount_type: discountFormData.discountType,
            ...(discountFormData.discountType === 'timed' && discountFormData.expirationHours
              ? { expiration_hours: parseInt(discountFormData.expirationHours, 10) }
              : {}),
          }
        : { clear_discount: true }

    updateListingItem(selectedListingDetail.id, payload, () => {
      const expirationTime =
        discountFormData.discountType === 'timed' && discountFormData.expirationHours
          ? Date.now() + parseInt(discountFormData.expirationHours, 10) * 60 * 60 * 1000
          : null

      setSelectedListingDetail({
        ...selectedListingDetail,
        ...(discountPercent > 0
          ? {
              discountPercent,
              discountType: discountFormData.discountType,
              discountExpiration: expirationTime,
              discountExpiresAt: expirationTime ? new Date(expirationTime).toISOString() : null,
            }
          : {
              discountPercent: undefined,
              discountType: undefined,
              discountExpiration: undefined,
              discountExpiresAt: undefined,
            }),
      })
      setShowDiscountModal(false)
      setDiscountFormData({
        discountPercent: '',
        discountType: 'manual',
        expirationHours: '',
      })
    })
  }

  const handleRemoveDiscount = () => {
    if (!selectedListingDetail) return

    updateListingItem(selectedListingDetail.id, { clear_discount: true }, () => {
      setSelectedListingDetail({
        ...selectedListingDetail,
        discountPercent: undefined,
        discountType: undefined,
        discountExpiration: undefined,
        discountExpiresAt: undefined,
      })
    })
  }

  const handleRegisterProduct = () => {
    if (isVendor) {
      router.visit('/dashboard/vendor/products/create')
      return
    }
    if (isOwnerManager && shop?.id) {
      router.visit(`/dashboard/owner-manager/stores/${shop.id}/products/create`)
      return
    }
    showSuccess('storeEdit', 'Register Product')
  }

  const closeCreateBundleModal = () => {
    setShowCreateBundleModal(false)
    setBundleFormData({
      bundleName: '',
      bundlePrice: '',
      bundleStock: '',
      bundleReorderLevel: '',
      selectedProducts: [],
      bundleDescription: '',
    })
  }

  const toggleBundleProduct = (productId) => {
    setBundleFormData((prev) => ({
      ...prev,
      selectedProducts: prev.selectedProducts.includes(productId)
        ? prev.selectedProducts.filter((id) => id !== productId)
        : [...prev.selectedProducts, productId],
    }))
  }

  const handleCreateBundle = () => {
    if (
      !bundleFormData.bundleName ||
      !bundleFormData.bundlePrice ||
      !bundleFormData.bundleStock ||
      !bundleFormData.bundleReorderLevel ||
      bundleFormData.selectedProducts.length === 0
    ) {
      alert('Please fill in all required fields and select at least one product.')
      return
    }

    if (!storeBundleUrl) return

    router.post(
      storeBundleUrl,
      {
        bundle_name: bundleFormData.bundleName,
        item_price: bundleFormData.bundlePrice,
        item_quantity: bundleFormData.bundleStock,
        reorder_level: bundleFormData.bundleReorderLevel,
        description: bundleFormData.bundleDescription || undefined,
        product_catalog_ids: bundleFormData.selectedProducts,
      },
      {
        preserveScroll: true,
        onSuccess: () => {
          setBundleFormData({
            bundleName: '',
            bundlePrice: '',
            bundleStock: '',
            bundleReorderLevel: '',
            selectedProducts: [],
            bundleDescription: '',
          })
          setShowCreateBundleModal(false)
          setShowBundleSuccessModal(true)
        },
      }
    )
  }

  const [productSearchQuery, setProductSearchQuery] = useState('')
  const [categoryFilter, setCategoryFilter] = useState('All')
  const [productStatusFilter, setProductStatusFilter] = useState('All')
  const [productSortBy, setProductSortBy] = useState('name')

  const productListings = useMemo(
    () => {
      const brandByProductName = new Map(
        product_catalog.map((entry) => [
          String(entry.product_name || '').toLowerCase(),
          entry.brand || '',
        ])
      )

      // Keep manual deactivations intact so enabling the catalog product restores its previous status.
      const visibleProducts = products.filter((product) =>
        (product.item_status || 'active').toLowerCase() !== 'active' ||
        product.can_restock !== false ||
        Number(product.item_quantity ?? 0) > 0
      )
      return visibleProducts.map((product) => {
        const images = Array.isArray(product.item_images) ? product.item_images : []
        const photos = images.length > 0 ? images.map(resolveCatalogImageUrl) : []
        const unit = [product.weight, product.metric].filter(Boolean).join(' ') || 'unit'
        const isActive = (product.item_status || 'active').toLowerCase() === 'active'

        const discountPercent = product.discount_percent
          ? parseFloat(product.discount_percent)
          : undefined

        return {
          id: product.id,
          productId: product.id,
          productCatalogId: product.product_catalog_id ?? null,
          stockMethod: product.stock_method,
          sharedStock: product.shared_stock_quantity,
          sharedReorder: product.shared_reorder_level,
          sharedUnit: product.shared_stock_unit,
          options: product.listing_options ?? [],
          productName: product.item_name || '',
          brand:
            product.brand ||
            brandByProductName.get(String(product.item_name || '').toLowerCase()) ||
            '',
          category: product.is_bundle ? 'Product Bundle' : (product.category_name || 'Uncategorized'),
          unit,
          price: parseFloat(product.item_price) || 0,
          discountPercent,
          discountType: product.discount_type || undefined,
          discountExpiresAt: product.discount_expires_at || undefined,
          discountExpiration: product.discount_expires_at
            ? new Date(product.discount_expires_at).getTime()
            : undefined,
          stock: product.item_quantity ?? 0,
          canRestock: product.can_restock !== false,
          reorderLevel: product.reorder_level ?? 5,
          popularity: product.sold_count ?? 0,
          photos,
          primaryPhotoIndex: 0,
          manualStatus: isActive ? 'Active' : 'Inactive',
          isBundle: Boolean(product.is_bundle),
          description: product.item_description || '',
          bundleProducts:
            product.is_bundle
              ? Array.isArray(product.bundle_products) && product.bundle_products.length > 0
                ? product.bundle_products.map(mapCatalogToRegisteredProduct)
                : resolveBundleIncludedProducts(product.item_description, product_catalog)
              : [],
          dateAdded: product.created_at || product.updated_at || new Date().toISOString(),
        }
      })
    },
    [products, product_catalog]
  )

  const isCatalogProductListed = (catalogProduct) =>
    productListings.some(
      (listing) =>
        (listing.productCatalogId && listing.productCatalogId === catalogProduct.id) ||
        listing.productName.toLowerCase() === catalogProduct.productName.toLowerCase()
    )

  const categories = useMemo(() => ['All', ...new Set(productListings.map((l) => l.category))], [productListings])

  const activeListings = useMemo(() => {
    return sortProductListings(
      productListings.filter((listing) => {
        if (isDeactivatedListing(listing)) return false
        const matchesCategory = categoryFilter === 'All' || listing.category === categoryFilter
        const matchesStatus = productStatusFilter === 'All' || getProductStatus(listing) === productStatusFilter
        return listingMatchesQuery(listing, productSearchQuery) && matchesCategory && matchesStatus
      }),
      productSortBy
    )
  }, [productListings, productSearchQuery, categoryFilter, productStatusFilter, productSortBy])

  const deactivatedListings = useMemo(() => {
    return sortProductListings(
      productListings.filter((listing) => {
        if (!isDeactivatedListing(listing)) return false
        const matchesCategory = categoryFilter === 'All' || listing.category === categoryFilter
        return listingMatchesQuery(listing, productSearchQuery) && matchesCategory
      }),
      productSortBy
    )
  }, [productListings, productSearchQuery, categoryFilter, productSortBy])

  const activeListingTotal = useMemo(
    () => productListings.filter((listing) => !isDeactivatedListing(listing)).length,
    [productListings]
  )
  const deactivatedListingTotal = productListings.length - activeListingTotal
  const [showExportOptions, setShowExportOptions] = useState(false)
  const [exportingListings, setExportingListings] = useState(false)
  const [exportError, setExportError] = useState('')
  const exportButton = useRef(null)
  const handleExportListings = async (format) => {
    if (exportingListings || activeListings.length === 0) return

    setExportingListings(true)
    setExportError('')
    const rows = activeListings.map((listing) => [
      listing.productName,
      listing.brand,
      listing.category,
      listing.unit,
      listing.price,
      listing.stock,
      getProductStatus(listing),
    ])

    try {
      const download = format === 'excel' ? downloadProductListingsExcel : downloadProductListingsPdf
      await download(rows)
    } catch (error) {
      console.error('Product listings export failed', error)
      setExportError('Could not download the report. Please try again.')
    } finally {
      setExportingListings(false)
    }
  }

  const canManageListing = (listing) => canAddListings && Boolean(getListingItemUpdateUrl(listing.id))
  const isListView = (isOwnerManager || isVendor) && listingView === 'list'

  const renderProductListings = (listings) => (
    isListView ? (
      <ProductListingTable
        key={JSON.stringify([listingPageSize, productSearchQuery, categoryFilter, productStatusFilter, productSortBy])}
        listings={listings}
        pageSize={listingPageSize}
        canManage={canManageListing}
        onOpen={handleOpenProductDetail}
        onSave={updateListingItem}
        onToggleStatus={handleProductStatusToggle}
      />
    ) : (
      <div className="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-6 gap-4">
        {listings.map((listing) => (
          <ProductListingCard
            key={listing.id}
            listing={listing}
            canManage={canManageListing(listing)}
            onOpen={handleOpenProductDetail}
            onToggleStatus={handleProductStatusToggle}
          />
        ))}
      </div>
    )
  )

  if (!shop || !store) {
    return (
      <PageLayout auth={auth} title="My Store">
        <div
          role="alert"
          className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900"
        >
          <p className="font-semibold">No shop assigned</p>
          <p className="mt-1 text-amber-800">
            Your vendor account is not linked to a store yet. Please contact an administrator.
          </p>
        </div>
      </PageLayout>
    )
  }

  return (
    <PageLayout auth={auth} title={`${shop.shop_name} — Store Information`} mainClassName="p-0">
      <div className="relative min-h-screen bg-[#F0F2F5]">
        <AnimatePresence>
          {showSuccessMessage && (
            <motion.div
              initial={{ opacity: 0, y: -50 }}
              animate={{ opacity: 1, y: 0 }}
              exit={{ opacity: 0, y: -50 }}
              transition={{ duration: 0.3 }}
              className="fixed top-4 left-1/2 -translate-x-1/2 z-[70] w-[500px] max-w-[90%]"
            >
              <div className="bg-[#00C950] text-white rounded-lg shadow-lg p-4 flex items-center gap-3">
                <div className="w-10 h-10 bg-white/20 rounded-full flex items-center justify-center flex-shrink-0">
                  <CheckCircle className="w-6 h-6" />
                </div>
                <div className="flex-1">
                  <h3 className="font-bold text-sm">
                    {successMessageType === 'add'
                      ? 'Vendor Added Successfully'
                      : successMessageType === 'reassign'
                        ? 'Vendor Reassigned Successfully'
                        : successMessageType === 'edit'
                          ? 'Vendor Updated Successfully'
                          : successMessageType === 'status'
                            ? 'Store Status Updated'
                            : successMessageType === 'product'
                              ? getProductSuccessTitle(successVendorName)
                              : successMessageType === 'branding'
                                ? 'Logo and Banner Updated'
                                : successMessageType === 'storeEdit'
                                  ? 'Store Information Updated'
                                  : 'Vendor Status Updated'}
                  </h3>
                  <p className="text-xs text-white/90 mt-0.5">
                    {successMessageType === 'add'
                      ? successVendorName
                      : successMessageType === 'reassign'
                        ? `${successVendorName} has been reassigned to ${store.storeName}`
                        : successMessageType === 'edit'
                          ? `${successVendorName}'s information has been updated`
                          : successMessageType === 'status'
                            ? `${successVendorName} is now ${store.status}`
                            : successMessageType === 'product'
                              ? successVendorName
                              : successMessageType === 'branding'
                                ? successVendorName
                                : successMessageType === 'storeEdit'
                                  ? `${successVendorName}'s information has been successfully updated`
                                  : `${successVendorName}'s status has been updated`}
                  </p>
                </div>
                <button onClick={() => setShowSuccessMessage(false)} className="p-1.5 hover:bg-white/20 rounded transition-colors">
                  <X className="w-4 h-4" />
                </button>
              </div>
            </motion.div>
          )}
        </AnimatePresence>
        {!isVendor && (
          <Link
            href={backRoute}
            className="absolute top-6 left-6 z-40 p-3 bg-white border border-[#E5E7EB] rounded-lg hover:bg-[#F9FAFB] transition-all group"
            title={isOwnerManager ? 'Back to My Stores' : `Back to ${agrivet.name}`}
          >
            <ArrowLeft className="w-5 h-5 text-[#6B7280] group-hover:text-[#102059]" />
          </Link>
        )}

        {/* Cover Photo */}
        <div className="bg-white">
          <div className="max-w-[1110px] mx-auto">
            <div className="relative">
              <div className="aspect-[4/1] bg-[#F8F9FB] overflow-hidden">
                {store.coverPhoto ? (
                  <img src={store.coverPhoto} alt={store.storeName} className="w-full h-full object-cover" />
                ) : (
                  <div className="flex h-full w-full items-center justify-center">
                    <Store className="h-16 w-16 text-[#E5E7EB]" aria-hidden />
                  </div>
                )}
              </div>
              {!isVendor && (
                <button
                  className="absolute top-4 right-4 w-10 h-10 bg-white/90 hover:bg-white rounded-full flex items-center justify-center shadow-lg transition-all hover:scale-110"
                  onClick={() => setShowEditCoverPhotoModal(true)}
                  title="Update cover photo"
                >
                  <Pencil className="w-5 h-5 text-[#244693]" />
                </button>
              )}
            </div>

            {/* Page Info */}
            <div className="border-b border-[#E5E7EB] px-0 pb-4">
              <div className="flex items-end gap-5">
                <div className="relative -mt-14 h-28 w-28 shrink-0">
                  <div className="h-full w-full overflow-hidden rounded-full border-4 border-white bg-[#F8F9FB] shadow-md">
                    {store.profilePhoto ? (
                      <img
                        src={store.profilePhoto}
                        alt={`${agrivet.name} logo`}
                        className="h-full w-full object-cover"
                      />
                    ) : (
                      <div className="flex h-full w-full items-center justify-center">
                        <Store className="h-10 w-10 text-[#D1D5DB]" aria-hidden />
                      </div>
                    )}
                  </div>
                  {isOwnerManager && (
                    <button
                      type="button"
                      className="absolute bottom-1 right-1 flex h-8 w-8 items-center justify-center rounded-full border border-[#E5E7EB] bg-white shadow-md transition-all hover:scale-110"
                      onClick={() => setShowBrandingModal(true)}
                      title="Update logo and banner"
                    >
                      <Pencil className="h-4 w-4 text-[#244693]" />
                    </button>
                  )}
                </div>
                <div className="min-w-0 flex-1 pt-4">
                  <h1 className="text-[32px] font-bold text-[#102059] leading-tight mb-1">{store.storeName}</h1>
                  <p className="text-sm text-[#65676B] mb-3">
                    {agrivet.name} {agrivet.status ? `(${asTitleStatus(agrivet.status)})` : ''}
                  </p>

                  <div className="flex items-center gap-3 justify-between">
                  <div className="flex items-center gap-3">
                    <button
                      type="button"
                      disabled={!canManageStoreStatus || isUpdatingStoreStatus}
                      onClick={openStoreStatusConfirm}
                      className={`relative inline-flex h-6 w-11 items-center rounded-full transition-all duration-300 ${
                        store.status === 'Active' ? 'bg-[#00C950]' : 'bg-[#D1D5DB]'
                      } ${canManageStoreStatus ? '' : 'opacity-60 cursor-not-allowed'}`}
                      title={
                        agrivetInactive
                          ? 'Inactive while the Agrivet is disabled'
                          : canManageStoreStatus
                          ? store.status === 'Active'
                            ? 'Deactivate store'
                            : 'Reactivate store'
                          : 'Status toggle shown for reference (read-only here)'
                      }
                      aria-pressed={store.status === 'Active'}
                      style={{ borderRadius: '0.7rem' }}
                    >
                      <span
                        className={`inline-block h-5 w-5 transform rounded-full bg-white transition-all duration-300 ${
                          store.status === 'Active' ? 'translate-x-[22px]' : 'translate-x-[2px]'
                        }`}
                      />
                    </button>
                    <span className={`text-sm font-semibold ${store.status === 'Active' ? 'text-[#00C950]' : 'text-[#65676B]'}`}>
                      {store.status}
                    </span>
                  </div>

                  {activeTab === 'about' && !isVendor && (
                    <button
                      className="px-4 py-2 bg-[#244693] text-white text-sm font-semibold rounded-lg hover:bg-[#1a3570] transition-colors flex items-center gap-2"
                      onClick={openEditStoreModal}
                    >
                      <Pencil className="w-4 h-4" />
                      Edit Info
                    </button>
                  )}
                </div>
              </div>
              </div>
            </div>

            {/* Tabs */}
            <div className="px-0">
              <div className="flex gap-2 pt-1 justify-between items-center">
                <div className="flex gap-2">
                  {visibleTabs.map((t) => (
                    <div
                      key={t}
                      className={`px-4 py-3 text-sm font-semibold ${
                        activeTab === t
                          ? 'text-[#244693] border-b-[3px] border-[#244693]'
                          : 'text-[#65676B] hover:bg-[#F0F2F5] rounded-t-lg cursor-pointer'
                      }`}
                      onClick={() => handleTabChange(t)}
                      role="button"
                      tabIndex={0}
                      onKeyDown={(e) => {
                        if (e.key === 'Enter' || e.key === ' ') handleTabChange(t)
                      }}
                    >
                      {t === 'about' ? 'About' : t.charAt(0).toUpperCase() + t.slice(1)}
                    </div>
                  ))}
                </div>
              </div>
            </div>
          </div>
        </div>

        {/* Main Content */}
        <div className="max-w-[1110px] mx-auto px-0 py-4 overflow-hidden">
          <AnimatePresence mode="wait" initial={false} custom={direction}>
            <motion.div
              key={activeTab}
              custom={direction}
              initial={{ x: direction > 0 ? 1000 : -1000, opacity: 0 }}
              animate={{ x: 0, opacity: 1 }}
              exit={{ x: direction > 0 ? -1000 : 1000, opacity: 0 }}
              transition={{ duration: 0.3, ease: 'easeInOut' }}
            >
              {activeTab === 'about' && (
                <div className="grid grid-cols-10 gap-4 items-start">
                  {/* Left Column */}
                  <div className="col-span-4 space-y-4" ref={leftColumnRef}>
                    <div className="bg-white rounded-lg border border-[#E5E7EB] p-4">
                      <h2 className="text-xl font-bold text-[#102059] mb-4">Address</h2>
                      <div className="mb-4">
                        <div className="flex items-start gap-3">
                          <MapPin className="w-5 h-5 text-[#244693] mt-0.5 flex-shrink-0" />
                          <div>
                            <p className="text-sm text-[#102059]">{store.street || '—'}</p>
                            <p className="text-sm text-[#102059]">
                              {[store.barangay, store.city].filter(Boolean).join(', ') || '—'}
                            </p>
                            <p className="text-sm text-[#102059]">
                              {[store.province, store.zipCode].filter(Boolean).join(' ') || '—'}
                            </p>
                          </div>
                        </div>
                      </div>

                      <div className="rounded-lg overflow-hidden border border-[#E5E7EB] h-[300px] mt-4">
                        <iframe
                          width="100%"
                          height="100%"
                          frameBorder="0"
                          scrolling="no"
                          marginHeight={0}
                          marginWidth={0}
                          src={`https://www.openstreetmap.org/export/embed.html?bbox=${store.longitude - 0.01},${
                            store.latitude - 0.01
                          },${store.longitude + 0.01},${store.latitude + 0.01}&layer=mapnik&marker=${store.latitude},${
                            store.longitude
                          }`}
                          style={{ border: 0 }}
                        />
                      </div>
                    </div>

                    <div className="bg-white rounded-lg border border-[#E5E7EB] p-4">
                      <h2 className="text-xl font-bold text-[#102059] mb-4">Operating Schedule</h2>
                      <div className="space-y-3">
                        <div className="flex items-start gap-3">
                          <Clock className="w-5 h-5 text-[#244693] mt-0.5 flex-shrink-0" />
                          <div>
                            <p className="text-xs text-[#65676B] mb-1">Operating Hours</p>
                            <p className="text-sm font-semibold text-[#102059]">{store.operatingHours}</p>
                          </div>
                        </div>
                        {store.halfDay && (
                          <div className="flex items-start gap-3">
                            <Clock className="w-5 h-5 text-[#244693] mt-0.5 flex-shrink-0" />
                            <div>
                              <p className="text-xs text-[#65676B] mb-1">Half-day</p>
                              <p className="text-sm font-semibold text-[#102059]">{store.halfDay}</p>
                            </div>
                          </div>
                        )}
                        <div className="flex items-start gap-3">
                          <Clock className="w-5 h-5 text-[#244693] mt-0.5 flex-shrink-0" />
                          <div>
                            <p className="text-xs text-[#65676B] mb-1">Operating Days</p>
                            <p className="text-sm font-semibold text-[#102059]">{store.operatingDays}</p>
                          </div>
                        </div>
                      </div>
                    </div>
                  </div>

                  {/* Right Column */}
                  <div className="col-span-6">
                    <div
                      className="bg-white rounded-lg border border-[#E5E7EB] p-4 flex flex-col"
                      style={{ height: leftColumnHeight > 0 ? `${leftColumnHeight}px` : 'auto' }}
                    >
                      <div className="flex items-center justify-between mb-4">
                        <h2 className="text-xl font-bold text-[#102059]">Ratings & Feedback</h2>
                        <div className="flex items-center gap-2">
                          <div className="flex items-center gap-1">
                            {[1, 2, 3, 4, 5].map((star) => (
                              <Star
                                key={star}
                                className={`w-5 h-5 ${
                                  star <= Math.floor(averageRating)
                                    ? 'fill-[#D3A218] text-[#D3A218]'
                                    : 'fill-[#E5E7EB] text-[#E5E7EB]'
                                }`}
                              />
                            ))}
                          </div>
                          <span className="text-lg font-bold text-[#102059]">{averageRating.toFixed(1)}</span>
                        </div>
                      </div>

                      {reviews.length > 0 && (
                        <div className="flex items-center gap-3 mb-4 pb-4 border-b border-[#E5E7EB]">
                          <Filter className="w-4 h-4 text-[#65676B]" />
                          <span className="text-xs text-[#65676B] mr-2">Filter by:</span>
                          <div className="flex items-center gap-2">
                            <button
                              onClick={() => setStarFilter(null)}
                              className={`px-3 py-1 text-xs rounded-full border transition-colors ${
                                starFilter === null
                                  ? 'bg-[#244693] text-white border-[#244693]'
                                  : 'bg-white text-[#65676B] border-[#E5E7EB] hover:border-[#244693]'
                              }`}
                            >
                              All
                            </button>
                            {[5, 4, 3, 2, 1].map((star) => (
                              <button
                                key={star}
                                onClick={() => setStarFilter(star)}
                                className={`px-3 py-1 text-xs rounded-full border transition-colors flex items-center gap-1 ${
                                  starFilter === star
                                    ? 'bg-[#244693] text-white border-[#244693]'
                                    : 'bg-white text-[#65676B] border-[#E5E7EB] hover:border-[#244693]'
                                }`}
                              >
                                <Star className={`w-3 h-3 ${starFilter === star ? 'fill-white' : 'fill-[#D3A218]'}`} />
                                {star}
                              </button>
                            ))}
                          </div>
                        </div>
                      )}

                      <div className="space-y-3 overflow-y-auto flex-1">
                        {filteredReviews.length > 0 ? (
                          filteredReviews.map((review) => (
                            <div
                              key={review.id}
                              className="border border-[#E5E7EB] rounded-lg p-4 hover:bg-[#F9FAFB] transition-colors"
                            >
                              <div className="flex items-start justify-between mb-2">
                                <div className="flex items-center gap-3">
                                  <div className="w-10 h-10 sm:w-12 sm:h-12 rounded-full overflow-hidden border border-[#E5E7EB] flex-shrink-0">
                                    {review.avatar ? (
                                      <img
                                        src={review.avatar}
                                        alt={reviewCustomerName(review)}
                                        className="w-full h-full object-cover"
                                      />
                                    ) : (
                                      <div className="w-full h-full bg-[#244693] flex items-center justify-center">
                                        <span className="text-white text-sm font-semibold">
                                          {reviewInitials(review)}
                                        </span>
                                      </div>
                                    )}
                                  </div>
                                  <div>
                                    <p className="text-sm font-semibold text-[#050505]">{reviewCustomerName(review)}</p>
                                    <p className="text-xs text-[#65676B]">
                                      {formatReviewDate(review.created_at || review.date)}
                                    </p>
                                  </div>
                                </div>
                                <div className="flex items-center gap-1">
                                  {[1, 2, 3, 4, 5].map((star) => (
                                    <Star
                                      key={star}
                                      className={`w-4 h-4 ${
                                        star <= review.rating
                                          ? 'fill-[#D3A218] text-[#D3A218]'
                                          : 'fill-[#E5E7EB] text-[#E5E7EB]'
                                      }`}
                                    />
                                  ))}
                                </div>
                              </div>
                              <p className="text-sm text-[#050505] leading-relaxed">
                                {review.comment || review.review_text}
                              </p>
                            </div>
                          ))
                        ) : (
                          <div className="text-center py-8">
                            <Star className="w-12 h-12 text-[#E5E7EB] mx-auto mb-2" />
                            <p className="text-sm text-[#65676B]">
                              {starFilter ? 'No reviews found for this rating' : 'No reviews yet'}
                            </p>
                          </div>
                        )}
                      </div>
                    </div>
                  </div>
                </div>
              )}

              {activeTab === 'vendors' && (
                <div className="bg-white rounded-lg border border-[#E5E7EB] min-h-[600px]">
                  <div className="border-b border-[#E5E7EB] p-6">
                    <div className="flex items-center justify-between">
                      <div>
                        <h2 className="text-xl font-bold text-[#102059] mb-1">Store Vendors</h2>
                        <p className="text-sm text-[#65676B]">Manage vendor access to this store</p>
                      </div>
                      <div className="flex items-center gap-3">
                        <button
                          onClick={() => setShowReassignModal(true)}
                          className="flex items-center gap-2 px-4 py-2.5 bg-white text-[#244693] border border-[#244693] text-sm font-semibold rounded-lg hover:bg-[#EEF2FF] transition-colors"
                        >
                          <UserCog className="w-4 h-4" />
                          Reassign Vendor
                        </button>
                        <Link
                          href={vendorRegistrationRoute}
                          className="flex items-center gap-2 px-4 py-2.5 bg-[#244693] text-sm font-semibold rounded-lg hover:bg-[#1a3570] transition-colors"
                          style={{ border:'1px solid #dee2e6', color: '#1f2d3d'}}
                        >
                          <UserPlus className="w-4 h-4" />
                          Add Vendor
                        </Link>
                      </div>
                    </div>
                  </div>

                  {flash?.error && (
                    <div className="mx-6 mt-6 rounded-lg border border-[#FECACA] bg-[#FEF2F2] px-4 py-3 text-sm text-[#991B1B]">
                      {flash.error}
                    </div>
                  )}

                  {vendors.length > 0 ? (
                    <div className="p-6">
                      <div className="space-y-3">
                        {vendors.map((v) => (
                          <div
                            key={v.id}
                            className="border border-[#E5E7EB] rounded-lg p-4 hover:bg-[#F9FAFB] transition-colors"
                          >
                            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 sm:gap-4">
                              <div className="flex items-center gap-3">
                                <div className="w-12 h-12 bg-[#102059] rounded-full flex items-center justify-center border border-[#E5E7EB] flex-shrink-0">
                                  <span className="text-sm font-bold text-white">{vendorInitials(v).toUpperCase()}</span>
                                </div>
                                <div className="flex-1 min-w-0">
                                  <h3 className="text-sm font-bold text-[#102059] truncate">{vendorDisplayName(v)}</h3>
                                  <p className="text-xs text-[#65676B] truncate">{v.email}</p>
                                  <p className="text-xs text-[#65676B]">{v.mobile_number || '—'}</p>
                                </div>
                              </div>

                              <div className="flex items-center justify-between sm:justify-end gap-3 sm:gap-4 pl-15 sm:pl-0">
                                <div className="text-left sm:text-right hidden sm:block">
                                  <p className="text-xs text-[#65676B]">Added on</p>
                                  <p className="text-sm font-semibold text-[#102059]">
                                    {v.created_at ? new Date(v.created_at.replace(' ', 'T')).toLocaleDateString() : '—'}
                                  </p>
                                </div>
                                <button
                                  type="button"
                                  onClick={() => openStatusConfirm(v)}
                                  disabled={isUpdatingVendorStatus || agrivetInactive}
                                  className={`relative inline-flex h-6 w-11 items-center rounded-full transition-all duration-300 flex-shrink-0 disabled:opacity-60 ${
                                    isVendorAssignmentActive(v) ? 'bg-[#00C950]' : 'bg-[#D1D5DB]'
                                  }`}
                                  title={agrivetInactive ? 'Inactive while the Agrivet is disabled' : isVendorAssignmentActive(v) ? 'Disable vendor' : 'Enable vendor'}
                                  aria-pressed={isVendorAssignmentActive(v)}
                                  style={{ borderRadius: '0.7rem' }}
                                >
                                  <span
                                    className={`inline-block h-5 w-5 transform rounded-full bg-white transition-all duration-300 ${
                                      isVendorAssignmentActive(v) ? 'translate-x-[22px]' : 'translate-x-[2px]'
                                    }`}
                                  />
                                </button>
                                {!isOwnerManager && (
                                  <>
                                    <Link
                                      href={vendorsRoute}
                                      className="p-2 text-[#244693] hover:bg-[#EEF2FF] rounded-lg transition-colors flex-shrink-0"
                                      title="Edit vendor"
                                    >
                                      <Pencil className="w-4 h-4" />
                                    </Link>
                                    <button
                                      className="p-2 text-[#E20E28] hover:bg-[#FEE2E2] rounded-lg transition-colors flex-shrink-0"
                                      title="Remove vendor (reference UI)"
                                      onClick={() => openRemoveVendor(v)}
                                    >
                                      <Trash2 className="w-4 h-4" />
                                    </button>
                                  </>
                                )}
                              </div>
                            </div>
                          </div>
                        ))}
                      </div>
                    </div>
                  ) : (
                    <div className="flex flex-col items-center justify-center py-20 px-6">
                      <div className="w-20 h-20 bg-[#F0F2F5] rounded-full flex items-center justify-center mb-4">
                        <Users className="w-10 h-10 text-[#65676B]" />
                      </div>
                      <h3 className="text-lg font-bold text-[#102059] mb-2">No Vendors Added</h3>
                      <p className="text-sm text-[#65676B] text-center max-w-md mb-6">
                        Add vendors to grant them access to manage this store's operations.
                      </p>
                      <Link
                        href={vendorRegistrationRoute}
                        className="flex items-center gap-2 px-5 py-2.5 bg-[#244693] text-white text-sm font-semibold rounded-lg hover:bg-[#1a3570] transition-colors"
                      >
                        <UserPlus className="w-4 h-4" />
                        Add Your First Vendor
                      </Link>
                    </div>
                  )}

                  <div className="mx-6 mb-6 bg-[#EEF2FF] border border-[#244693]/20 rounded-lg p-4">
                    <div className="flex gap-3">
                      <div className="flex-shrink-0 w-5 h-5 bg-[#244693] rounded-full flex items-center justify-center mt-0.5">
                        <span className="text-white text-xs font-bold">i</span>
                      </div>
                      <div>
                        <p className="text-sm font-semibold text-[#102059] mb-1">About Store Vendors</p>
                        <p className="text-xs text-[#65676B] leading-relaxed mb-2">
                          Vendors can help manage daily store operations including inventory, orders, and customer feedback.
                        </p>
                        <p className="text-xs text-[#65676B] leading-relaxed">
                          Note: Admin permission rules depend on your backend roles. This page is UI-parity reference.
                        </p>
                      </div>
                    </div>
                  </div>
                </div>
              )}

              {activeTab === 'products' && (
                <div className="bg-white rounded-lg border border-[#E5E7EB] p-8 min-h-[600px]">
                  {flash?.error && (
                    <div className="mb-4 rounded-lg border border-[#FECACA] bg-[#FEF2F2] px-4 py-3 text-sm text-[#991B1B]">
                      {flash.error}
                    </div>
                  )}
                  <div className="mb-6 flex flex-wrap items-start justify-between gap-4">
                    <div>
                      <h2 className="text-lg font-bold text-[#102059] mb-1">Product Listings</h2>
                      <p className="text-sm text-[#6B7280]">
                        {activeListings.length}{' '}
                        {activeListings.length === 1 ? 'listing' : 'listings'}
                        {activeListingTotal !== activeListings.length && ` of ${activeListingTotal} active`}
                      </p>
                    </div>
                    {canAddListings && (
                      <div className="flex flex-wrap gap-3">
                        <button
                          type="button"
                          onClick={() => setShowAddProductModal(true)}
                          className="flex items-center gap-2 px-4 py-2.5 bg-[#102059] text-white text-sm font-semibold rounded-lg hover:bg-[#244693] transition-colors"
                        >
                          <Plus className="w-4 h-4" />
                          Add Product
                        </button>
                        <button
                          type="button"
                          onClick={handleRegisterProduct}
                          className="flex items-center gap-2 px-4 py-2.5 bg-white border-2 border-[#102059] text-[#102059] text-sm font-semibold rounded-lg hover:bg-[#F8F9FB] transition-colors"
                        >
                          <Package className="w-4 h-4" />
                          Register Product
                        </button>
                        <button
                          type="button"
                          onClick={() => setShowCreateBundleModal(true)}
                          className="flex items-center gap-2 px-4 py-2.5 border-2 border-[#D3A218] text-[#D3A218] text-sm font-semibold rounded-lg hover:bg-[#FFFBF0] transition-colors"
                        >
                          <Package className="w-4 h-4" />
                          Create Bundle
                        </button>
                        <div
                          className="relative"
                          onBlur={(event) => {
                            if (!event.currentTarget.contains(event.relatedTarget)) setShowExportOptions(false)
                          }}
                          onKeyDown={(event) => {
                            if (event.key === 'Escape' && showExportOptions) {
                              setShowExportOptions(false)
                              exportButton.current?.focus()
                            }
                          }}
                        >
                          <button
                            ref={exportButton}
                            type="button"
                            onClick={() => setShowExportOptions(!showExportOptions)}
                            aria-expanded={showExportOptions}
                            disabled={activeListings.length === 0 || exportingListings}
                            className="flex items-center gap-2 px-4 py-2.5 border-2 border-[#187647] text-[#187647] text-sm font-semibold rounded-lg hover:bg-[#F0FDF4] transition-colors disabled:cursor-not-allowed disabled:opacity-50"
                          >
                            <Download className="w-4 h-4" aria-hidden="true" />
                            {exportingListings ? 'Exporting…' : 'Export'}
                            <ChevronDown className="w-4 h-4" aria-hidden="true" />
                          </button>
                          {showExportOptions && activeListings.length > 0 && (
                            <div className="absolute right-0 z-20 mt-2 w-52 rounded-lg border border-gray-200 bg-white p-1 shadow-lg">
                              {[['excel', 'Download Excel (.xlsx)'], ['pdf', 'Download PDF (.pdf)']].map(([format, label]) => (
                                <button
                                  key={format}
                                  type="button"
                                  onClick={() => {
                                    setShowExportOptions(false)
                                    void handleExportListings(format)
                                  }}
                                  className="block w-full rounded-md px-3 py-2 text-left text-sm font-medium text-gray-700 hover:bg-green-50 focus-visible:bg-green-50"
                                >
                                  {label}
                                </button>
                              ))}
                            </div>
                          )}
                        </div>
                      </div>
                    )}
                  </div>

                  {exportError && <p role="alert" className="mb-4 text-sm text-red-700">{exportError}</p>}

                  {(isOwnerManager || isVendor) && (
                    <div className="mb-4 inline-flex rounded-lg border border-[#E5E7EB] bg-[#F9FAFB] p-1" role="group" aria-label="Product display">
                      {[{ id: 'grid', label: 'Grid', Icon: LayoutGrid }, { id: 'list', label: 'List', Icon: List }].map(
                        ({ id, label, Icon }) => (
                          <button
                            key={id}
                            type="button"
                            aria-pressed={listingView === id}
                            onClick={() => changeListingView(id)}
                            className={`flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-semibold ${
                              listingView === id ? 'bg-[#102059] text-white' : 'text-[#4B5563] hover:bg-[#E5E7EB]'
                            }`}
                          >
                            <Icon className="h-4 w-4" aria-hidden="true" />
                            {label}
                          </button>
                        ),
                      )}
                    </div>
                  )}

                  <div className="mb-6">
                    <div className="flex flex-col gap-4">
                      <div className={`grid grid-cols-2 gap-4 ${isListView ? 'md:grid-cols-5' : 'md:grid-cols-4'}`}>
                        <div className="relative">
                          <Search className="absolute left-3 top-1/2 -translate-y-1/2 text-[#9CA3AF]" />
                          <input
                            type="text"
                            placeholder="Search"
                            value={productSearchQuery}
                            onChange={(e) => setProductSearchQuery(e.target.value)}
                            className="w-full pl-10 pr-4 py-2 text-sm border border-[#E5E7EB] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#102059] focus:border-transparent"
                          />
                        </div>
                        <div>
                          <select
                            value={categoryFilter}
                            onChange={(e) => setCategoryFilter(e.target.value)}
                            className="w-full text-sm border border-[#E5E7EB] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#102059] focus:border-transparent px-[20px] py-[8px] bg-[#ffffff]"
                          >
                            {categories.map((cat) => (
                              <option key={cat} value={cat}>
                                {cat === 'All' ? 'All Categories' : cat}
                              </option>
                            ))}
                          </select>
                        </div>
                        <div>
                          <select
                            value={productStatusFilter}
                            onChange={(e) => setProductStatusFilter(e.target.value)}
                            className="w-full text-sm border border-[#E5E7EB] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#102059] focus:border-transparent px-[20px] py-[8px] bg-[#ffffff]"
                          >
                            <option value="All">All Statuses</option>
                            <option value="Active">Active</option>
                            <option value="Low">Low</option>
                            <option value="Out">Out</option>
                          </select>
                        </div>
                        <div>
                          <select
                            value={productSortBy}
                            onChange={(e) => setProductSortBy(e.target.value)}
                            className="w-full text-sm border border-[#E5E7EB] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#102059] focus:border-transparent px-[20px] py-[8px] bg-[#ffffff]"
                          >
                            <option value="name">Sort by Name</option>
                            <option value="date">Date Added</option>
                            <option value="popularity">Popularity</option>
                          </select>
                        </div>
                        {isListView && (
                          <select
                            aria-label="Products per page"
                            value={listingPageSize}
                            onChange={(event) => setListingPageSize(Number(event.target.value))}
                            className="w-full rounded-lg border border-[#E5E7EB] bg-white px-5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#102059]"
                          >
                            {[10, 25, 50].map((size) => <option key={size} value={size}>Show {size}</option>)}
                          </select>
                        )}
                      </div>
                    </div>
                  </div>

                  {activeListings.length === 0 ? (
                    <div className="flex items-center justify-center py-16">
                      <div className="text-center">
                        <Package className="w-16 h-16 text-[#E5E7EB] mx-auto mb-4" />
                        <h2 className="text-xl font-bold text-[#102059] mb-2">
                          {productListings.length === 0
                            ? 'No Product Listings Yet'
                            : activeListingTotal === 0
                              ? 'No Active Listings'
                              : 'No Matching Products'}
                        </h2>
                        <p className="text-sm text-[#6B7280] mb-4">
                          {productListings.length === 0
                            ? canAddListings
                              ? 'Start adding products from the registered catalog to this store.'
                              : "This store hasn't added any product listings yet."
                            : activeListingTotal === 0
                              ? 'Deactivated products and bundles are listed below.'
                              : 'Try adjusting your filters or search query.'}
                        </p>
                      </div>
                    </div>
                  ) : (
                    renderProductListings(activeListings)
                  )}

                  <div className="mt-10 border-t border-[#E5E7EB] pt-8">
                    <div className="mb-6">
                      <h2 className="text-lg font-bold text-[#102059] mb-1">Deactivated Products and Bundles</h2>
                      <p className="text-sm text-[#6B7280]">
                        {deactivatedListings.length}{' '}
                        {deactivatedListings.length === 1 ? 'listing' : 'listings'}
                        {deactivatedListingTotal !== deactivatedListings.length &&
                          ` of ${deactivatedListingTotal}`}
                        . These stay off sale until you reactivate them.
                      </p>
                    </div>
                    {deactivatedListings.length === 0 ? (
                      <div className="flex items-center justify-center py-10">
                        <p className="text-sm text-[#6B7280]">
                          {deactivatedListingTotal === 0
                            ? 'No deactivated products or bundles.'
                            : 'No matching deactivated products or bundles.'}
                        </p>
                      </div>
                    ) : (
                      renderProductListings(deactivatedListings)
                    )}
                  </div>
                </div>
              )}

              {activeTab === 'orders' && isVendor && (
                <div className="space-y-4">
                  {flash?.success && (
                    <div className="rounded-lg border border-[#BBF7D0] bg-[#F0FDF4] px-4 py-3 text-sm text-[#166534]">
                      {flash.success}
                    </div>
                  )}
                  {flash?.error && (
                    <div className="rounded-lg border border-[#FECACA] bg-[#FEF2F2] px-4 py-3 text-sm text-[#991B1B]">
                      {flash.error}
                    </div>
                  )}
                  <OwnerManagerOrdersPanel
                    orders={orders}
                    deliveryMethods={deliveryMethods}
                    preparingItemStatusId={preparingItemStatusId}
                    ordersApiBasePath={vendorOrdersApiBasePath}
                  />
                </div>
              )}

              {activeTab === 'insights' && (
                <div className="space-y-6">
                  <div className="flex items-center justify-between mb-4">
                    <h2 className="text-xl font-bold text-[#102059]">Store Insights</h2>
                    <div className="flex items-center gap-1 bg-[#F0F2F5] rounded-full p-1">
                      {['weekly', 'monthly', 'yearly'].map((p) => (
                        <button
                          key={p}
                          type="button"
                          onClick={() => setInsightsPeriod(p)}
                          className={`px-3 py-1.5 text-xs font-semibold rounded-full transition-all ${
                            insightsPeriod === p
                              ? 'bg-white text-[#244693] shadow-sm'
                              : 'text-[#65676B] hover:text-[#102059]'
                          }`}
                        >
                          {p.charAt(0).toUpperCase() + p.slice(1)}
                        </button>
                      ))}
                    </div>
                  </div>

                  <div className="space-y-4">
                    <div className="flex items-center gap-3">
                      <div className="w-10 h-10 bg-[#E3F2FD] rounded-lg flex items-center justify-center">
                        <Users className="w-5 h-5 text-[#244693]" />
                      </div>
                      <h3 className="text-lg font-bold text-[#102059]">Customer Metrics</h3>
                    </div>

                    <div className="grid grid-cols-4 gap-4">
                      <div className="bg-white rounded-lg border border-[#E5E7EB] p-4 relative group">
                        <div className="flex items-center justify-between mb-3">
                          <div className="w-10 h-10 bg-[#E3F2FD] rounded-full flex items-center justify-center">
                            <UserPlus className="w-5 h-5 text-[#244693]" />
                          </div>
                          <InsightTrendBadge trend={periodInsights.trends?.newCustomers} />
                        </div>
                        <h3 className="text-2xl font-bold text-[#102059] mb-1">
                          {formatInsightNumber(periodInsights.newCustomers)}
                        </h3>
                        <div className="flex items-center gap-2">
                          <p className="text-sm text-[#65676B]">New Customers</p>
                          <div className="relative">
                            <Info className="w-3.5 h-3.5 text-[#244693] cursor-help" />
                            <div className="absolute left-0 bottom-full mb-2 w-64 bg-[#102059] text-white text-xs rounded-lg p-3 opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 z-10 shadow-lg">
                              <p className="font-semibold mb-1">Customer Acquisition</p>
                              <p>
                                Tracks first-time customers. Shows marketing effectiveness and brand reach. Growth
                                indicates successful customer acquisition strategies.
                              </p>
                              <div className="absolute left-4 top-full w-0 h-0 border-l-4 border-r-4 border-t-4 border-transparent border-t-[#102059]" />
                            </div>
                          </div>
                        </div>
                      </div>

                      <div className="bg-white rounded-lg border border-[#E5E7EB] p-4 relative group">
                        <div className="flex items-center justify-between mb-3">
                          <div className="w-10 h-10 bg-[#FFF3E0] rounded-full flex items-center justify-center">
                            <Users className="w-5 h-5 text-[#D3A218]" />
                          </div>
                          <InsightTrendBadge trend={periodInsights.trends?.returningCustomers} />
                        </div>
                        <h3 className="text-2xl font-bold text-[#102059] mb-1">
                          {formatInsightNumber(periodInsights.returningCustomers)}
                        </h3>
                        <div className="flex items-center gap-2">
                          <p className="text-sm text-[#65676B]">Returning Customers</p>
                          <div className="relative">
                            <Info className="w-3.5 h-3.5 text-[#D3A218] cursor-help" />
                            <div className="absolute left-0 bottom-full mb-2 w-64 bg-[#102059] text-white text-xs rounded-lg p-3 opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 z-10 shadow-lg">
                              <p className="font-semibold mb-1">Customer Loyalty</p>
                              <p>
                                Measures repeat business. Indicates product quality and customer satisfaction. High
                                numbers mean lower acquisition costs and sustainable revenue.
                              </p>
                              <div className="absolute left-4 top-full w-0 h-0 border-l-4 border-r-4 border-t-4 border-transparent border-t-[#102059]" />
                            </div>
                          </div>
                        </div>
                      </div>

                      <div className="bg-white rounded-lg border border-[#E5E7EB] p-4 relative group">
                        <div className="flex items-center justify-between mb-3">
                          <div className="w-10 h-10 bg-[#F3E5F5] rounded-full flex items-center justify-center">
                            <Users className="w-5 h-5 text-[#9C27B0]" />
                          </div>
                          <InsightTrendBadge trend={periodInsights.trends?.totalCustomers} />
                        </div>
                        <h3 className="text-2xl font-bold text-[#102059] mb-1">
                          {formatInsightNumber(periodInsights.totalCustomers)}
                        </h3>
                        <div className="flex items-center gap-2">
                          <p className="text-sm text-[#65676B]">Total Customers</p>
                          <div className="relative">
                            <Info className="w-3.5 h-3.5 text-[#9C27B0] cursor-help" />
                            <div className="absolute left-0 bottom-full mb-2 w-64 bg-[#102059] text-white text-xs rounded-lg p-3 opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 z-10 shadow-lg">
                              <p className="font-semibold mb-1">Market Reach</p>
                              <p>
                                Shows overall customer base size. Reflects brand presence and market penetration.
                                Growth indicates expanding market share and business scale.
                              </p>
                              <div className="absolute left-4 top-full w-0 h-0 border-l-4 border-r-4 border-t-4 border-transparent border-t-[#102059]" />
                            </div>
                          </div>
                        </div>
                      </div>

                      <div className="bg-white rounded-lg border border-[#E5E7EB] p-4 relative group">
                        <div className="flex items-center justify-between mb-3">
                          <div className="w-10 h-10 bg-[#E8F5E9] rounded-full flex items-center justify-center">
                            <CheckCircle className="w-5 h-5 text-[#00C950]" />
                          </div>
                          <InsightTrendBadge trend={periodInsights.trends?.retentionRate} />
                        </div>
                        <h3 className="text-2xl font-bold text-[#102059] mb-1">
                          {formatRetentionRate(periodInsights.retentionRate)}
                        </h3>
                        <div className="flex items-center gap-2">
                          <p className="text-sm text-[#65676B]">Retention Rate</p>
                          <div className="relative">
                            <Info className="w-3.5 h-3.5 text-[#00C950] cursor-help" />
                            <div className="absolute right-0 bottom-full mb-2 w-64 bg-[#102059] text-white text-xs rounded-lg p-3 opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 z-10 shadow-lg">
                              <p className="font-semibold mb-1">Business Sustainability</p>
                              <p>
                                Percentage of customers who return. Critical for long-term success. Higher rates mean
                                stable revenue, reduced marketing costs, and strong customer relationships.
                              </p>
                              <div className="absolute right-4 top-full w-0 h-0 border-l-4 border-r-4 border-t-4 border-transparent border-t-[#102059]" />
                            </div>
                          </div>
                        </div>
                      </div>
                    </div>

                    <div className="bg-white rounded-lg border border-[#E5E7EB] p-6">
                      <div className="flex items-center gap-2 mb-6 group relative">
                        <h3 className="text-lg font-bold text-[#102059]">Customer Analysis</h3>
                        <Info className="w-4 h-4 text-[#244693] cursor-help" />
                        <div className="absolute left-0 top-full mt-2 w-80 bg-[#102059] text-white text-xs rounded-lg p-3 opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 z-10 shadow-lg">
                          <p className="font-semibold mb-1">Customer Acquisition vs Retention Insights</p>
                          <p>
                            This chart compares new and returning customers over time. Use it to balance marketing
                            spend between acquiring new customers and retaining existing ones.
                          </p>
                          <div className="absolute left-4 -top-2 w-0 h-0 border-l-4 border-r-4 border-b-4 border-transparent border-b-[#102059]" />
                        </div>
                      </div>
                      {periodInsights.customerChart.length === 0 ? (
                        <InsightChartEmpty />
                      ) : (
                        <ResponsiveContainer width="100%" height={350}>
                          <BarChart
                            key={`customer-chart-${insightsPeriod}`}
                            data={periodInsights.customerChart}
                            margin={{ top: 5, right: 30, left: 20, bottom: 5 }}
                          >
                            <CartesianGrid strokeDasharray="3 3" stroke="#E5E7EB" />
                            <XAxis dataKey="name" stroke="#65676B" style={{ fontSize: '12px' }} />
                            <YAxis stroke="#65676B" style={{ fontSize: '12px' }} />
                            <Tooltip
                              contentStyle={{
                                backgroundColor: 'white',
                                border: '1px solid #E5E7EB',
                                borderRadius: '8px',
                                fontSize: '12px',
                              }}
                            />
                            <Legend wrapperStyle={{ fontSize: '12px', paddingTop: '20px' }} />
                            <Bar dataKey="new" fill="#244693" name="New Customers" radius={[4, 4, 0, 0]} />
                            <Bar dataKey="returning" fill="#D3A218" name="Returning Customers" radius={[4, 4, 0, 0]} />
                          </BarChart>
                        </ResponsiveContainer>
                      )}
                    </div>
                  </div>

                  <div className="space-y-4">
                    <div className="flex items-center gap-3">
                      <div className="w-10 h-10 bg-[#FFF3E0] rounded-lg flex items-center justify-center">
                        <ShoppingCart className="w-5 h-5 text-[#D3A218]" />
                      </div>
                      <h3 className="text-lg font-bold text-[#102059]">Sales Performance</h3>
                    </div>

                    <div className="grid grid-cols-2 gap-4">
                      <div className="bg-white rounded-lg border border-[#E5E7EB] p-4 relative group">
                        <div className="flex items-center justify-between mb-3">
                          <div className="w-10 h-10 bg-[#FFF3E0] rounded-full flex items-center justify-center">
                            <ShoppingCart className="w-5 h-5 text-[#D3A218]" />
                          </div>
                          <InsightTrendBadge trend={periodInsights.trends?.orderCount} />
                        </div>
                        <h3 className="text-2xl font-bold text-[#102059] mb-1">
                          {formatInsightNumber(periodInsights.orderCount)}
                        </h3>
                        <div className="flex items-center gap-2">
                          <p className="text-sm text-[#65676B]">Number of Orders</p>
                          <div className="relative">
                            <Info className="w-3.5 h-3.5 text-[#D3A218] cursor-help" />
                            <div className="absolute left-0 bottom-full mb-2 w-64 bg-[#102059] text-white text-xs rounded-lg p-3 opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 z-10 shadow-lg">
                              <p className="font-semibold mb-1">Transaction Volume</p>
                              <p>
                                Total purchase transactions. Indicates business activity and customer engagement.
                                Track trends to optimize inventory, staffing, and operations.
                              </p>
                              <div className="absolute left-4 top-full w-0 h-0 border-l-4 border-r-4 border-t-4 border-transparent border-t-[#102059]" />
                            </div>
                          </div>
                        </div>
                      </div>

                      <div className="bg-white rounded-lg border border-[#E5E7EB] p-4 relative group">
                        <div className="flex items-center justify-between mb-3">
                          <div className="w-10 h-10 bg-[#E3F2FD] rounded-full flex items-center justify-center">
                            <Package className="w-5 h-5 text-[#244693]" />
                          </div>
                          <InsightTrendBadge trend={periodInsights.trends?.productsSold} />
                        </div>
                        <h3 className="text-2xl font-bold text-[#102059] mb-1">
                          {formatInsightNumber(periodInsights.productsSold)}
                        </h3>
                        <div className="flex items-center gap-2">
                          <p className="text-sm text-[#65676B]">Products Sold</p>
                          <div className="relative">
                            <Info className="w-3.5 h-3.5 text-[#244693] cursor-help" />
                            <div className="absolute left-0 bottom-full mb-2 w-64 bg-[#102059] text-white text-xs rounded-lg p-3 opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 z-10 shadow-lg">
                              <p className="font-semibold mb-1">Inventory Performance</p>
                              <p>
                                Total items moved. Shows product demand and inventory turnover. Use to identify
                                best-sellers, plan restocking, and optimize product mix.
                              </p>
                              <div className="absolute left-4 top-full w-0 h-0 border-l-4 border-r-4 border-t-4 border-transparent border-t-[#102059]" />
                            </div>
                          </div>
                        </div>
                      </div>
                    </div>
                  </div>

                  <div className="space-y-4">
                    <div className="flex items-center gap-3">
                      <div className="w-10 h-10 bg-[#FFEBEE] rounded-lg flex items-center justify-center">
                        <TrendingUp className="w-5 h-5 text-[#E20E28]" />
                      </div>
                      <h3 className="text-lg font-bold text-[#102059]">Financial Performance</h3>
                    </div>

                    <div className="grid grid-cols-2 gap-4">
                      <div className="bg-white rounded-lg border border-[#E5E7EB] p-4 relative group">
                        <div className="flex items-center justify-between mb-3">
                          <div className="w-10 h-10 bg-[#FFEBEE] rounded-full flex items-center justify-center">
                            <TrendingUp className="w-5 h-5 text-[#E20E28]" />
                          </div>
                          <InsightTrendBadge trend={periodInsights.trends?.revenue} />
                        </div>
                        <h3 className="text-2xl font-bold text-[#102059] mb-1">
                          {formatInsightCurrency(periodInsights.revenue)}
                        </h3>
                        <div className="flex items-center gap-2">
                          <p className="text-sm text-[#65676B]">Revenue Growth</p>
                          <div className="relative">
                            <Info className="w-3.5 h-3.5 text-[#E20E28] cursor-help" />
                            <div className="absolute left-0 bottom-full mb-2 w-64 bg-[#102059] text-white text-xs rounded-lg p-3 opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 z-10 shadow-lg">
                              <p className="font-semibold mb-1">Financial Health</p>
                              <p>
                                Total income growth vs previous period. Key profitability indicator. Use to assess
                                business viability, plan expansion, and make investment decisions.
                              </p>
                              <div className="absolute left-4 top-full w-0 h-0 border-l-4 border-r-4 border-t-4 border-transparent border-t-[#102059]" />
                            </div>
                          </div>
                        </div>
                      </div>

                      <div className="bg-white rounded-lg border border-[#E5E7EB] p-4 relative group">
                        <div className="flex items-center justify-between mb-3">
                          <div className="w-10 h-10 bg-[#E8F5E9] rounded-full flex items-center justify-center">
                            <Wallet className="w-5 h-5 text-[#00C950]" />
                          </div>
                        </div>
                        <h3 className="text-2xl font-bold text-[#102059] mb-1">
                          {formatInsightCurrency(shop?.wallet_balance)}
                        </h3>
                        <div className="flex items-center gap-2">
                          <p className="text-sm text-[#65676B]">Wallet</p>
                          <div className="relative">
                            <Info className="w-3.5 h-3.5 text-[#00C950] cursor-help" />
                            <div className="absolute left-0 bottom-full mb-2 w-64 bg-[#102059] text-white text-xs rounded-lg p-3 opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 z-10 shadow-lg">
                              <p className="font-semibold mb-1">Available for Payout</p>
                              <p>
                                Current shop wallet balance from completed sales, minus previous payouts.
                                This is the amount awaiting payout.
                              </p>
                              <div className="absolute left-4 top-full w-0 h-0 border-l-4 border-r-4 border-t-4 border-transparent border-t-[#102059]" />
                            </div>
                          </div>
                        </div>
                      </div>
                    </div>

                    <div className="bg-white rounded-lg border border-[#E5E7EB] p-6">
                      <div className="flex items-center gap-2 mb-6 group relative">
                        <h3 className="text-lg font-bold text-[#102059]">Revenue Trend</h3>
                        <Info className="w-4 h-4 text-[#244693] cursor-help" />
                        <div className="absolute left-0 top-full mt-2 w-80 bg-[#102059] text-white text-xs rounded-lg p-3 opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 z-10 shadow-lg">
                          <p className="font-semibold mb-1">Financial & Order Performance Tracking</p>
                          <p>
                            This dual-axis chart shows revenue (blue, left axis) and order volume (gold, right axis)
                            trends. Use it to identify peak sales periods, seasonal patterns, and growth opportunities.
                          </p>
                          <div className="absolute left-4 -top-2 w-0 h-0 border-l-4 border-r-4 border-b-4 border-transparent border-b-[#102059]" />
                        </div>
                      </div>
                      {periodInsights.revenueChart.length === 0 ? (
                        <InsightChartEmpty />
                      ) : (
                        <ResponsiveContainer width="100%" height={350}>
                          <LineChart
                            key={`revenue-chart-${insightsPeriod}`}
                            data={periodInsights.revenueChart}
                            margin={{ top: 5, right: 30, left: 20, bottom: 5 }}
                          >
                            <CartesianGrid strokeDasharray="3 3" stroke="#E5E7EB" />
                            <XAxis dataKey="name" stroke="#65676B" style={{ fontSize: '12px' }} />
                            <YAxis
                              yAxisId="left"
                              stroke="#244693"
                              style={{ fontSize: '12px' }}
                              tickFormatter={(value) => (value >= 1000 ? `₱${value / 1000}K` : `₱${value}`)}
                            />
                            <YAxis yAxisId="right" orientation="right" stroke="#D3A218" style={{ fontSize: '12px' }} />
                            <Tooltip
                              contentStyle={{
                                backgroundColor: 'white',
                                border: '1px solid #E5E7EB',
                                borderRadius: '8px',
                                fontSize: '12px',
                              }}
                              formatter={(value, name) => {
                                if (name === 'Revenue') {
                                  return [`₱${Number(value).toLocaleString()}`, 'Revenue']
                                }
                                return [value, 'Orders']
                              }}
                            />
                            <Legend wrapperStyle={{ fontSize: '12px', paddingTop: '20px' }} />
                            <Line
                              type="monotone"
                              dataKey="revenue"
                              stroke="#244693"
                              strokeWidth={3}
                              dot={{ fill: '#244693', r: 4 }}
                              activeDot={{ r: 6 }}
                              name="Revenue"
                              yAxisId="left"
                            />
                            <Line
                              type="monotone"
                              dataKey="orders"
                              stroke="#D3A218"
                              strokeWidth={3}
                              dot={{ fill: '#D3A218', r: 4 }}
                              activeDot={{ r: 6 }}
                              name="Orders"
                              yAxisId="right"
                            />
                          </LineChart>
                        </ResponsiveContainer>
                      )}
                    </div>
                  </div>
                </div>
              )}
            </motion.div>
          </AnimatePresence>
        </div>

        {/* Edit Store Information Modal */}
        {showEditStoreModal && (
          <div className="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
            <div className="bg-white rounded-xl max-w-3xl w-full max-h-[90vh] overflow-y-auto">
              <div className="sticky top-0 bg-white border-b border-[#E5E7EB] px-6 py-4 flex items-center justify-between">
                <h3 className="text-xl font-bold text-[#102059]">Edit Store Information</h3>
                <button
                  className="w-8 h-8 bg-[#F0F2F5] hover:bg-[#E5E7EB] rounded-full flex items-center justify-center text-[#65676B] transition-colors"
                  onClick={() => setShowEditStoreModal(false)}
                >
                  <X className="w-4 h-4" />
                </button>
              </div>
              <div className="p-6 space-y-6">
                <div>
                  <label className="block text-sm font-semibold text-[#102059] mb-2">Store Name</label>
                  <input
                    type="text"
                    value={editStoreData.storeName}
                    onChange={(e) => setEditStoreData({ ...editStoreData, storeName: e.target.value })}
                    className="w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg text-sm text-[#102059] focus:outline-none focus:border-[#244693]"
                    placeholder="Enter store name"
                  />
                </div>
                <div>
                  <label className="block text-sm font-semibold text-[#102059] mb-2">Contact Number</label>
                  <input
                    type="text"
                    value={editStoreData.contactNumber}
                    onChange={(e) => setEditStoreData({ ...editStoreData, contactNumber: e.target.value })}
                    className="w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg text-sm text-[#102059] focus:outline-none focus:border-[#244693]"
                    placeholder="e.g. 09171234567"
                  />
                </div>
                <div>
                  <label className="block text-sm font-semibold text-[#102059] mb-2">
                    Pin Location
                  </label>
                  <PinLocationMap
                    key={`store-edit-map-${shop?.id}`}
                    height={320}
                    zones={zonesForMap}
                    shopLocations={shopsForMap}
                    initialLat={editStoreData.shopLat}
                    initialLng={editStoreData.shopLong}
                    initialAddress={editStoreData.street}
                    initialCity={editStoreData.city}
                    initialProvince={editStoreData.province}
                    initialPostalCode={editStoreData.zipCode}
                    onLocationSelect={(loc) => {
                      setEditStoreData((prev) => ({
                        ...prev,
                        street: loc.address ?? prev.street,
                        barangay: loc.barangay ?? prev.barangay,
                        city: loc.city ?? prev.city,
                        province: loc.province ?? prev.province,
                        zipCode: loc.postal_code
                          ? String(loc.postal_code).replace(/\D/g, '').slice(0, 4)
                          : prev.zipCode,
                        shopLat: loc.latitude != null ? String(loc.latitude) : '',
                        shopLong: loc.longitude != null ? String(loc.longitude) : '',
                      }))
                    }}
                  />
                  <p className="text-xs text-[#65676B] mt-2">
                    Click the map to place or move the pin. Address fields below update automatically.
                  </p>
                </div>
                <div className="grid grid-cols-2 gap-4">
                  <div>
                    <label className="block text-sm font-semibold text-[#102059] mb-2">Street</label>
                    <input
                      type="text"
                      value={editStoreData.street}
                      onChange={(e) => setEditStoreData({ ...editStoreData, street: e.target.value })}
                      className="w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg text-sm text-[#102059] focus:outline-none focus:border-[#244693]"
                      placeholder="Street address"
                    />
                  </div>
                  <div>
                    <label className="block text-sm font-semibold text-[#102059] mb-2">Barangay</label>
                    <input
                      type="text"
                      value={editStoreData.barangay}
                      onChange={(e) => setEditStoreData({ ...editStoreData, barangay: e.target.value })}
                      className="w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg text-sm text-[#102059] focus:outline-none focus:border-[#244693]"
                      placeholder="Barangay"
                    />
                  </div>
                </div>
                <div className="grid grid-cols-2 gap-4">
                  <div>
                    <label className="block text-sm font-semibold text-[#102059] mb-2">City/Municipality</label>
                    <input
                      type="text"
                      value={editStoreData.city}
                      onChange={(e) => setEditStoreData({ ...editStoreData, city: e.target.value })}
                      className="w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg text-sm text-[#102059] focus:outline-none focus:border-[#244693]"
                      placeholder="City/Municipality"
                    />
                  </div>
                  <div>
                    <label className="block text-sm font-semibold text-[#102059] mb-2">Province</label>
                    <input
                      type="text"
                      value={editStoreData.province}
                      onChange={(e) => setEditStoreData({ ...editStoreData, province: e.target.value })}
                      className="w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg text-sm text-[#102059] focus:outline-none focus:border-[#244693]"
                      placeholder="Province"
                    />
                  </div>
                </div>
                <div className="grid grid-cols-2 gap-4">
                  <div>
                    <label className="block text-sm font-semibold text-[#102059] mb-2" htmlFor="edit-store-zip-code">
                      Zip Code
                    </label>
                    <input
                      id="edit-store-zip-code"
                      type="text"
                      inputMode="numeric"
                      maxLength={4}
                      value={editStoreData.zipCode}
                      onChange={(e) =>
                        setEditStoreData({
                          ...editStoreData,
                          zipCode: e.target.value.replace(/\D/g, '').slice(0, 4),
                        })
                      }
                      className="w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg text-sm text-[#102059] focus:outline-none focus:border-[#244693]"
                      placeholder="e.g. 6000"
                    />
                  </div>
                </div>
                <div>
                  <label className="block text-sm font-semibold text-[#102059] mb-2">
                    Operating Days <span className="text-[#E20E28]">*</span>
                  </label>
                  <div className="grid grid-cols-7 gap-2">
                    {['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map((day, index) => {
                      const fullDay = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'][index]
                      const isSelected = editStoreData.operatingDays.includes(fullDay)
                      return (
                        <button
                          key={day}
                          type="button"
                          onClick={() => {
                            setEditStoreData({
                              ...editStoreData,
                              operatingDays: isSelected
                                ? editStoreData.operatingDays.filter((d) => d !== fullDay)
                                : [...editStoreData.operatingDays, fullDay],
                            })
                          }}
                          className={`py-3 px-2 text-xs font-semibold rounded-lg border-2 transition-all ${
                            isSelected
                              ? 'bg-[#102059] border-[#102059] text-white'
                              : 'bg-white border-[#E5E7EB] text-[#6B7280] hover:border-[#102059]'
                          }`}
                        >
                          {day}
                        </button>
                      )
                    })}
                  </div>
                  {editStoreData.operatingDays.length > 0 && (
                    <div className="mt-3 pt-3 border-t border-[#E5E7EB]">
                      <p className="text-xs text-[#102059]">
                        <span className="font-semibold">Selected:</span>{' '}
                        {editStoreData.operatingDays
                          .slice()
                          .sort((a, b) => {
                            const order = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']
                            return order.indexOf(a) - order.indexOf(b)
                          })
                          .join(', ')}
                      </p>
                    </div>
                  )}
                </div>
                <div>
                  <label className="block text-sm font-semibold text-[#102059] mb-2">
                    Operating Hours <span className="text-[#E20E28]">*</span>
                  </label>
                  <div className="grid grid-cols-2 gap-4">
                    <div>
                      <label className="block text-xs text-[#65676B] mb-2">Opening Time <span className="text-[#E20E28]">*</span></label>
                      <input
                        type="time"
                        value={editStoreData.openingTime}
                        onChange={(e) => setEditStoreData({ ...editStoreData, openingTime: e.target.value })}
                        className="w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg text-sm text-[#102059] focus:outline-none focus:border-[#244693]"
                      />
                    </div>
                    <div>
                      <label className="block text-xs text-[#65676B] mb-2">Closing Time <span className="text-[#E20E28]">*</span></label>
                      <input
                        type="time"
                        value={editStoreData.closingTime}
                        onChange={(e) => setEditStoreData({ ...editStoreData, closingTime: e.target.value })}
                        className="w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg text-sm text-[#102059] focus:outline-none focus:border-[#244693]"
                      />
                    </div>
                  </div>
                </div>
                <HalfDayHoursFields
                  operatingDays={editStoreData.operatingDays}
                  day={editStoreData.halfDay}
                  opening={editStoreData.halfDayOpening}
                  closing={editStoreData.halfDayClosing}
                  error={scheduleError}
                  onChange={(next) => {
                    setScheduleError('')
                    setEditStoreData((current) => ({
                      ...current,
                      halfDay: next.day,
                      halfDayOpening: next.opening,
                      halfDayClosing: next.closing,
                    }))
                  }}
                />
              </div>
              <div className="sticky bottom-0 bg-white border-t border-[#E5E7EB] px-6 py-4 flex items-center justify-end gap-3">
                <button
                  className="px-4 py-2.5 bg-white text-[#65676B] border border-[#E5E7EB] text-sm font-semibold rounded-lg hover:bg-[#F9FAFB] transition-colors"
                  onClick={() => setShowEditStoreModal(false)}
                >
                  Cancel
                </button>
                <button
                  className="px-4 py-2.5 bg-[#244693] text-white text-sm font-semibold rounded-lg hover:bg-[#1a3570] transition-colors"
                  onClick={handleSaveStoreInfo}
                >
                  Save Changes
                </button>
              </div>
            </div>
          </div>
        )}

        {/* Edit Store Information Confirm Modal */}
        {showEditStoreConfirmModal && (
          <div className="fixed inset-0 bg-black/50 z-[60] flex items-center justify-center p-4">
            <div className="bg-white rounded-xl max-w-md w-full p-6">
              <div className="flex items-center justify-between mb-4">
                <h3 className="text-xl font-bold text-[#102059]">Save Changes</h3>
                <button
                  className="w-8 h-8 bg-[#F0F2F5] hover:bg-[#E5E7EB] rounded-full flex items-center justify-center text-[#65676B] transition-colors"
                  onClick={() => setShowEditStoreConfirmModal(false)}
                >
                  <X className="w-4 h-4" />
                </button>
              </div>
              <p className="text-sm text-[#65676B] leading-relaxed">
                Are you sure you want to save changes to <span className="font-semibold text-[#102059]">{editStoreData.storeName}</span>?
              </p>
              <div className="flex items-center justify-end mt-6 gap-2">
                <button
                  className="px-4 py-2.5 bg-white border border-[#E5E7EB] text-sm font-semibold rounded-lg hover:bg-[#F9FAFB] transition-colors"
                  onClick={() => setShowEditStoreConfirmModal(false)}
                >
                  Cancel
                </button>
                <button
                  className="px-4 py-2.5 bg-[#244693] text-white text-sm font-semibold rounded-lg hover:bg-[#1a3570] transition-colors"
                  onClick={handleConfirmSaveStoreInfo}
                >
                  Confirm
                </button>
              </div>
            </div>
          </div>
        )}

        {showStoreStatusConfirmModal && store && (
          <div className="fixed inset-0 bg-black/50 z-[60] flex items-center justify-center p-4">
            <div className="bg-white rounded-xl max-w-md w-full p-6">
              <div className="flex items-center justify-between mb-4">
                <h3 className="text-xl font-bold text-[#102059]">
                  {store.status === 'Active' ? 'Deactivate Store' : 'Reactivate Store'}
                </h3>
                <button
                  className="w-8 h-8 bg-[#F0F2F5] hover:bg-[#E5E7EB] rounded-full flex items-center justify-center text-[#65676B] transition-colors disabled:opacity-50"
                  onClick={() => setShowStoreStatusConfirmModal(false)}
                  disabled={isUpdatingStoreStatus}
                >
                  <X className="w-4 h-4" />
                </button>
              </div>
              <p className="text-sm text-[#65676B] leading-relaxed">
                {store.status === 'Active' ? (
                  <>
                    Are you sure you want to deactivate{' '}
                    <span className="font-semibold text-[#102059]">{store.storeName}</span>? The store
                    will not be visible to customers.
                  </>
                ) : (
                  <>
                    Are you sure you want to reactivate{' '}
                    <span className="font-semibold text-[#102059]">{store.storeName}</span>? The store
                    will be visible to customers again.
                  </>
                )}
              </p>
              <div className="flex items-center justify-end mt-6 gap-2">
                <button
                  className="px-4 py-2.5 bg-white border border-[#E5E7EB] text-sm font-semibold rounded-lg hover:bg-[#F9FAFB] transition-colors disabled:opacity-50"
                  onClick={() => setShowStoreStatusConfirmModal(false)}
                  disabled={isUpdatingStoreStatus}
                >
                  Cancel
                </button>
                <button
                  className={`px-4 py-2.5 text-white text-sm font-semibold rounded-lg transition-colors disabled:opacity-50 disabled:cursor-not-allowed ${
                    store.status === 'Active'
                      ? 'bg-[#E20E28] hover:bg-[#C10D23]'
                      : 'bg-[#00C950] hover:bg-[#00B548]'
                  }`}
                  onClick={confirmStoreStatusChange}
                  disabled={isUpdatingStoreStatus}
                >
                  {isUpdatingStoreStatus
                    ? store.status === 'Active'
                      ? 'Deactivating...'
                      : 'Reactivating...'
                    : store.status === 'Active'
                      ? 'Deactivate Store'
                      : 'Reactivate Store'}
                </button>
              </div>
            </div>
          </div>
        )}

        {isOwnerManager && (
          <AgrivetBrandingModal
            open={showBrandingModal}
            onClose={() => setShowBrandingModal(false)}
            logoUrl={agrivet?.logo_url}
            bannerUrl={agrivet?.banner_url}
          />
        )}

        {/* Update Cover Photo Modal */}
        {showEditCoverPhotoModal && (
          <div className="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
            <div className="bg-white rounded-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
              <div className="sticky top-0 bg-white border-b border-[#E5E7EB] px-6 py-4 flex items-center justify-between">
                <h3 className="text-xl font-bold text-[#102059]">Update Cover Photo</h3>
                <button
                  className="w-8 h-8 bg-[#F0F2F5] hover:bg-[#E5E7EB] rounded-full flex items-center justify-center text-[#65676B] transition-colors"
                  onClick={() => { setShowEditCoverPhotoModal(false); setCoverPhotoPreview(null) }}
                >
                  <X className="w-4 h-4" />
                </button>
              </div>
              <div className="p-6 space-y-6">
                <div>
                  <label className="block text-sm font-semibold text-[#102059] mb-3">Upload New Cover Photo</label>
                  <input
                    type="file"
                    accept="image/*"
                    onChange={handleCoverPhotoUpload}
                    className="w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg text-sm text-[#102059] focus:outline-none focus:border-[#244693] file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-[#244693] file:text-white hover:file:bg-[#1a3570] file:cursor-pointer"
                  />
                </div>
                {coverPhotoPreview && (
                  <div>
                    <label className="block text-sm font-semibold text-[#102059] mb-3">Preview</label>
                    <div className="aspect-[4/1] rounded-lg overflow-hidden border border-[#E5E7EB]">
                      <img src={coverPhotoPreview} alt="Cover Photo Preview" className="w-full h-full object-cover" />
                    </div>
                  </div>
                )}
              </div>
              <div className="sticky bottom-0 bg-white border-t border-[#E5E7EB] px-6 py-4 flex items-center justify-end gap-3">
                <button
                  className="px-4 py-2.5 bg-white text-[#65676B] border border-[#E5E7EB] text-sm font-semibold rounded-lg hover:bg-[#F9FAFB] transition-colors"
                  onClick={() => { setShowEditCoverPhotoModal(false); setCoverPhotoPreview(null) }}
                >
                  Cancel
                </button>
                <button
                  className="px-4 py-2.5 bg-[#244693] text-white text-sm font-semibold rounded-lg hover:bg-[#1a3570] transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                  onClick={handleSaveCoverPhoto}
                  disabled={!coverPhotoPreview}
                >
                  Save Changes
                </button>
              </div>
            </div>
          </div>
        )}

        {/* Cover Photo Confirm Modal */}
        {showCoverPhotoConfirmModal && (
          <div className="fixed inset-0 bg-black/50 z-[60] flex items-center justify-center p-4">
            <div className="bg-white rounded-xl max-w-md w-full p-6">
              <div className="flex items-center justify-between mb-4">
                <h3 className="text-xl font-bold text-[#102059]">Update Cover Photo</h3>
                <button
                  className="w-8 h-8 bg-[#F0F2F5] hover:bg-[#E5E7EB] rounded-full flex items-center justify-center text-[#65676B] transition-colors"
                  onClick={() => setShowCoverPhotoConfirmModal(false)}
                >
                  <X className="w-4 h-4" />
                </button>
              </div>
              <p className="text-sm text-[#65676B] leading-relaxed">
                Are you sure you want to update the cover photo for <span className="font-semibold text-[#102059]">{store.storeName}</span>?
              </p>
              <div className="flex items-center justify-end mt-6 gap-2">
                <button
                  className="px-4 py-2.5 bg-white border border-[#E5E7EB] text-sm font-semibold rounded-lg hover:bg-[#F9FAFB] transition-colors"
                  onClick={() => setShowCoverPhotoConfirmModal(false)}
                >
                  Cancel
                </button>
                <button
                  className="px-4 py-2.5 bg-[#244693] text-white text-sm font-semibold rounded-lg hover:bg-[#1a3570] transition-colors"
                  onClick={handleConfirmSaveCoverPhoto}
                >
                  Confirm
                </button>
              </div>
            </div>
          </div>
        )}

        {/* Reassign Vendor Modal */}
        {showReassignModal && (
          <div className="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4" onClick={closeReassignModal}>
            <div
              className="bg-white rounded-lg w-[560px] max-w-[90%] max-h-[85vh] flex flex-col"
              onClick={(e) => e.stopPropagation()}
            >
              <div className="p-6 border-b border-[#E5E7EB]">
                <div className="flex items-center justify-between mb-2">
                  <h2 className="text-xl font-bold text-[#102059]">Reassign Vendor</h2>
                  <button
                    className="p-2 text-[#65676B] hover:text-[#102059] transition-colors"
                    onClick={closeReassignModal}
                  >
                    <X className="w-4 h-4" />
                  </button>
                </div>
                <p className="text-sm text-[#65676B]">
                  Move a vendor from another store under <span className="font-semibold text-[#102059]">{agrivet.name}</span> to{' '}
                  <span className="font-semibold text-[#102059]">{store.storeName}</span>.
                </p>
              </div>

              {reassignableVendors.length > 0 && (
                <div className="px-6 pt-4">
                  <div className="relative">
                    <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-[#65676B]" />
                    <input
                      type="text"
                      placeholder="Search by name, email, or store..."
                      value={reassignSearchQuery}
                      onChange={(e) => setReassignSearchQuery(e.target.value)}
                      className="w-full pl-10 pr-4 py-2.5 border border-[#E5E7EB] rounded-lg text-sm text-[#102059] placeholder:text-[#65676B] focus:outline-none focus:ring-2 focus:ring-[#244693]/20 focus:border-[#244693]"
                    />
                  </div>
                </div>
              )}

              <div className="flex-1 overflow-y-auto p-6">
                {reassignableVendors.length === 0 ? (
                  <div className="flex flex-col items-center justify-center py-10 text-center">
                    <div className="w-16 h-16 bg-[#F0F2F5] rounded-full flex items-center justify-center mb-4">
                      <Users className="w-8 h-8 text-[#65676B]" />
                    </div>
                    <h3 className="text-base font-bold text-[#102059] mb-1">No Vendors Available</h3>
                    <p className="text-sm text-[#65676B] max-w-sm">
                      All vendors under this Agrivet are already assigned to this store, or no other stores have vendors yet.
                    </p>
                  </div>
                ) : filteredReassignableVendors.length === 0 ? (
                  <div className="flex flex-col items-center justify-center py-10 text-center">
                    <Search className="w-8 h-8 text-[#65676B] mb-3" />
                    <p className="text-sm text-[#65676B]">No vendors match your search.</p>
                  </div>
                ) : (
                  <div className="space-y-3">
                    {filteredReassignableVendors.map((v) => (
                      <div
                        key={`${v.id}-${v.shop_id}`}
                        className="border border-[#E5E7EB] rounded-lg p-4 hover:bg-[#F9FAFB] transition-colors"
                      >
                        <div className="flex items-center justify-between gap-4">
                          <div className="flex items-center gap-3 min-w-0 flex-1">
                            <div className="w-10 h-10 bg-[#102059] rounded-full flex items-center justify-center flex-shrink-0">
                              <span className="text-xs font-bold text-white">{vendorInitials(v).toUpperCase()}</span>
                            </div>
                            <div className="min-w-0 flex-1">
                              <h3 className="text-sm font-bold text-[#102059] truncate">{vendorDisplayName(v)}</h3>
                              <p className="text-xs text-[#65676B] truncate">{v.email}</p>
                              <p className="text-xs text-[#244693] font-medium mt-0.5 truncate">
                                Currently at: {v.shop_name}
                              </p>
                            </div>
                          </div>
                          <button
                            type="button"
                            onClick={() => handleReassignVendor(v)}
                            disabled={reassigningVendorId === v.id}
                            className="flex-shrink-0 px-4 py-2 bg-[#244693] text-white text-sm font-semibold rounded-lg hover:bg-[#1a3570] transition-colors disabled:opacity-60 disabled:cursor-not-allowed"
                          >
                            {reassigningVendorId === v.id ? 'Reassigning...' : 'Reassign'}
                          </button>
                        </div>
                      </div>
                    ))}
                  </div>
                )}
              </div>

              <div className="p-6 border-t border-[#E5E7EB] flex justify-end">
                <button
                  type="button"
                  className="px-4 py-2.5 bg-white border border-[#E5E7EB] text-sm font-semibold rounded-lg hover:bg-[#F9FAFB]"
                  onClick={closeReassignModal}
                >
                  Close
                </button>
              </div>
            </div>
          </div>
        )}

        {/* Vendor Status Confirmation Modal */}
        {showVendorStatusConfirmModal && vendorToToggle && (
          <div className="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
            <div className="bg-white rounded-lg p-6 w-[400px] max-w-[90%]">
              <div className="flex items-center justify-between mb-4">
                <h2 className="text-xl font-bold text-[#102059]">Confirm Status Change</h2>
                <button className="p-2 text-[#65676B] hover:text-[#102059] transition-colors" onClick={cancelStatusChange}>
                  <X className="w-4 h-4" />
                </button>
              </div>
              <p className="text-sm text-[#65676B] leading-relaxed">
                {isVendorAssignmentActive(vendorToToggle) ? 'Disable' : 'Enable'}{' '}
                <span className="font-semibold text-[#102059]">{vendorDisplayName(vendorToToggle)}</span>?
                {isVendorAssignmentActive(vendorToToggle)
                  ? ' They will not be able to sign in or manage this store.'
                  : ' They will be able to sign in and manage this store again.'}
              </p>
              <div className="flex items-center justify-end mt-6 gap-2">
                <button
                  className="px-4 py-2.5 bg-white border border-[#E5E7EB] text-sm font-semibold rounded-lg hover:bg-[#F9FAFB] disabled:opacity-50"
                  onClick={cancelStatusChange}
                  disabled={isUpdatingVendorStatus}
                >
                  Cancel
                </button>
                <button
                  className="px-4 py-2.5 bg-[#244693] text-white text-sm font-semibold rounded-lg hover:bg-[#1a3570] disabled:opacity-50"
                  onClick={confirmStatusChange}
                  disabled={isUpdatingVendorStatus}
                >
                  {isUpdatingVendorStatus ? 'Saving...' : 'Confirm'}
                </button>
              </div>
            </div>
          </div>
        )}

        {/* Add Product Modal */}
        {showAddProductModal && (
          <div className="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
            <div className="bg-white rounded-lg border border-[#E5E7EB] w-full max-w-4xl max-h-[90vh] overflow-hidden flex flex-col">
              <div className="flex items-center justify-between p-6 border-b border-[#E5E7EB]">
                <div>
                  <h2 className="text-xl font-bold text-[#102059]">Add Product to Store</h2>
                  <p className="text-sm text-[#6B7280] mt-1">
                    Choose from registered products and set listing details
                  </p>
                </div>
                <button
                  type="button"
                  onClick={closeAddProductModal}
                  className="p-2 hover:bg-[#F9FAFB] rounded-lg transition-colors"
                >
                  <X className="w-5 h-5 text-[#6B7280]" />
                </button>
              </div>

              <div className="flex-1 overflow-y-auto p-6">
                {!selectedCatalogProduct ? (
                  <div>
                    <h3 className="text-sm font-semibold text-[#102059] mb-4">Select a Product</h3>

                    <div className="relative mb-6">
                      <div className="relative">
                        <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-[#6B7280]" />
                        <input
                          type="text"
                          value={productAddSearchQuery}
                          onChange={(e) => setProductAddSearchQuery(e.target.value)}
                          onFocus={() => setShowProductAddSuggestions(true)}
                          onBlur={() => setTimeout(() => setShowProductAddSuggestions(false), 200)}
                          placeholder="Search products by name or category..."
                          className="w-full pl-10 pr-4 py-3 border border-[#E5E7EB] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#102059] focus:border-transparent text-sm"
                        />
                        {productAddSearchQuery && (
                          <button
                            type="button"
                            onClick={() => {
                              setProductAddSearchQuery('')
                              setShowProductAddSuggestions(false)
                            }}
                            className="absolute right-3 top-1/2 -translate-y-1/2 text-[#6B7280] hover:text-[#102059]"
                          >
                            <X className="w-4 h-4" />
                          </button>
                        )}
                      </div>

                      {showProductAddSuggestions && productAddSearchQuery.trim() && (
                        <div className="absolute z-20 mt-2 w-full bg-white border border-[#E5E7EB] rounded-lg shadow-lg max-h-64 overflow-y-auto">
                          {filteredCatalogProducts.length === 0 ? (
                            <div className="px-4 py-8 text-center">
                              <p className="text-sm text-[#6B7280]">No products found</p>
                            </div>
                          ) : (
                            filteredCatalogProducts.map((product) => {
                              const listed = isCatalogProductListed(product)
                              return (
                                <div
                                  key={product.id}
                                  onClick={() => {
                                    if (listed) return
                                    selectListingProduct(product)
                                    setProductAddSearchQuery('')
                                    setShowProductAddSuggestions(false)
                                  }}
                                  className={`px-4 py-3 border-b border-[#E5E7EB] last:border-b-0 transition-colors ${
                                    listed
                                      ? 'opacity-50 cursor-not-allowed bg-[#F9FAFB]'
                                      : 'cursor-pointer hover:bg-[#F9FAFB]'
                                  }`}
                                >
                                  <div className="flex items-center gap-3">
                                    <div className="w-12 h-12 bg-[#F9FAFB] rounded-lg overflow-hidden flex-shrink-0">
                                      <img
                                        src={product.image}
                                        alt={product.productName}
                                        className="w-full h-full object-cover"
                                      />
                                    </div>
                                    <div className="flex-1 min-w-0">
                                      <h4 className="text-sm font-semibold text-[#102059] truncate">
                                        {product.productName}
                                      </h4>
                                      <p className="text-xs text-[#6B7280] truncate">
                                        {product.brand ? `${product.brand} • ` : ''}
                                        {product.category}
                                      </p>
                                    </div>
                                  </div>
                                </div>
                              )
                            })
                          )}
                        </div>
                      )}
                    </div>

                    {registeredProducts.length === 0 ? (
                      <div className="text-center py-12">
                        <Package className="w-16 h-16 text-[#E5E7EB] mx-auto mb-4" />
                        <h3 className="text-lg font-bold text-[#102059] mb-2">No Registered Products</h3>
                        <p className="text-sm text-[#6B7280]">
                          Please register products in the catalog first before creating listings.
                        </p>
                      </div>
                    ) : filteredCatalogProducts.length === 0 ? (
                      <div className="col-span-3 text-center py-12">
                        <p className="text-sm text-[#6B7280]">No products found matching your search</p>
                      </div>
                    ) : (
                      <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                        {filteredCatalogProducts.map((product) => {
                          const listed = isCatalogProductListed(product)
                          return (
                            <div
                              key={product.id}
                              onClick={() => !listed && selectListingProduct(product)}
                              className={`border rounded-lg p-4 transition-all ${
                                listed
                                  ? 'border-[#E5E7EB] bg-[#F9FAFB] opacity-50 cursor-not-allowed'
                                  : 'border-[#E5E7EB] cursor-pointer hover:border-[#102059] hover:shadow-md'
                              }`}
                            >
                              <div className="aspect-square bg-[#F9FAFB] rounded-lg mb-3 overflow-hidden">
                                <img
                                  src={product.image}
                                  alt={product.productName}
                                  className="w-full h-full object-cover"
                                />
                              </div>
                              <h4 className="text-sm font-semibold text-[#102059] mb-1">{product.productName}</h4>
                              <p className="text-xs text-[#6B7280]">{product.category}</p>
                              {listed && (
                                <p className="text-xs text-[#9CA3AF] mt-2">Already listed</p>
                              )}
                            </div>
                          )
                        })}
                      </div>
                    )}
                  </div>
                ) : (
                  <div>
                    <button
                      type="button"
                      onClick={() => setSelectedCatalogProduct(null)}
                      className="flex items-center gap-2 text-sm text-[#244693] hover:text-[#102059] mb-4"
                    >
                      <ArrowLeft className="w-4 h-4" />
                      Back to products
                    </button>

                    <div className="bg-[#F9FAFB] border border-[#E5E7EB] rounded-lg p-4 mb-6">
                      <div className="flex gap-4">
                        <div className="w-20 h-20 bg-white rounded-lg overflow-hidden flex-shrink-0">
                          <img
                            src={selectedCatalogProduct.image}
                            alt={selectedCatalogProduct.productName}
                            className="w-full h-full object-cover"
                          />
                        </div>
                        <div>
                          <h4 className="text-sm font-bold text-[#102059]">{selectedCatalogProduct.productName}</h4>
                          <p className="text-xs text-[#6B7280] mt-1">
                            {selectedCatalogProduct.brand
                              ? `${selectedCatalogProduct.brand} • `
                              : ''}
                            {selectedCatalogProduct.category}
                          </p>
                        </div>
                      </div>
                    </div>

                    <form id="add-listing" onSubmit={handleSaveListing}>
                    {hasCatalogOptions ? (
                      <ListingOptionsFields options={selectedCatalogProduct.selling_options} data={listingFormData} setData={setListingFormData} />
                    ) : (
                    <div className="space-y-4">
                      <div className="grid grid-cols-2 gap-4">
                        <div>
                          <label className="text-xs font-semibold text-[#102059] uppercase tracking-wider block mb-2">
                            Price (₱) *
                          </label>
                          <input
                            type="number"
                            min="0"
                            step="0.01"
                            required
                            value={listingFormData.price}
                            onChange={(e) =>
                              setListingFormData({ ...listingFormData, price: e.target.value })
                            }
                            className="w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#102059] focus:border-transparent text-sm"
                            placeholder="0.00"
                          />
                        </div>
                        <div>
                          <label className="text-xs font-semibold text-[#102059] uppercase tracking-wider block mb-2">
                            Stock Quantity *
                          </label>
                          <input
                            type="number"
                            min="0"
                            required
                            value={listingFormData.stock}
                            onChange={(e) =>
                              setListingFormData({ ...listingFormData, stock: e.target.value })
                            }
                            className="w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#102059] focus:border-transparent text-sm"
                            placeholder="0"
                          />
                        </div>
                      </div>

                      <div className="grid grid-cols-2 gap-4">
                        <div>
                          <label className="text-xs font-semibold text-[#102059] uppercase tracking-wider block mb-2">
                            Reorder Level *
                          </label>
                          <input
                            type="number"
                            min="0"
                            required
                            value={listingFormData.reorderLevel}
                            onChange={(e) =>
                              setListingFormData({ ...listingFormData, reorderLevel: e.target.value })
                            }
                            className="w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#102059] focus:border-transparent text-sm"
                            placeholder="0"
                          />
                        </div>
                      </div>
                    </div>
                    )}
                    </form>
                  </div>
                )}
              </div>

              {selectedCatalogProduct && (
                <div className="flex items-center justify-end gap-3 p-6 border-t border-[#E5E7EB]">
                  <button
                    type="button"
                    onClick={closeAddProductModal}
                    className="px-6 py-2.5 bg-white border border-[#E5E7EB] text-[#6B7280] rounded-lg hover:bg-[#F9FAFB] transition-colors text-sm font-medium"
                  >
                    Cancel
                  </button>
                  <button
                    type="submit"
                    form="add-listing"
                    disabled={!storeListingUrl}
                    className="px-6 py-2.5 bg-[#102059] text-white rounded-lg hover:bg-[#244693] transition-colors text-sm font-medium disabled:opacity-50 disabled:cursor-not-allowed"
                  >
                    Add Product
                  </button>
                </div>
              )}
            </div>
          </div>
        )}

        {/* Create Bundle Modal */}
        {showCreateBundleModal && (
          <div className="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
            <div className="bg-white rounded-lg border border-[#E5E7EB] w-full max-w-4xl max-h-[90vh] overflow-hidden flex flex-col">
              <div className="flex items-center justify-between p-6 border-b border-[#E5E7EB]">
                <div>
                  <h2 className="text-xl font-bold text-[#102059]">Create Product Bundle</h2>
                  <p className="text-sm text-[#6B7280] mt-1">
                    Combine multiple products into a promotional bundle
                  </p>
                </div>
                <button
                  type="button"
                  onClick={closeCreateBundleModal}
                  className="p-2 hover:bg-[#F9FAFB] rounded-lg transition-colors"
                >
                  <X className="w-5 h-5 text-[#6B7280]" />
                </button>
              </div>
              <div className="flex-1 overflow-y-auto p-6">
                <form className="space-y-6" onSubmit={(e) => e.preventDefault()}>
                  <div>
                    <h3 className="text-sm font-semibold text-[#102059] mb-4">Bundle Details</h3>
                    <div className="space-y-4">
                      <div>
                        <label className="text-xs font-semibold text-[#102059] uppercase tracking-wider block mb-2">
                          Bundle Name *
                        </label>
                        <input
                          type="text"
                          value={bundleFormData.bundleName}
                          onChange={(e) =>
                            setBundleFormData({ ...bundleFormData, bundleName: e.target.value })
                          }
                          className="w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#102059] focus:border-transparent text-sm"
                          placeholder="e.g., Starter Kit, Ultimate Care Package"
                        />
                      </div>

                      <div className="grid grid-cols-3 gap-4">
                        <div>
                          <label className="text-xs font-semibold text-[#102059] uppercase tracking-wider block mb-2">
                            Bundle Price (₱) *
                          </label>
                          <input
                            type="number"
                            value={bundleFormData.bundlePrice}
                            onChange={(e) =>
                              setBundleFormData({ ...bundleFormData, bundlePrice: e.target.value })
                            }
                            className="w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#102059] focus:border-transparent text-sm"
                            placeholder="0.00"
                          />
                        </div>
                        <div>
                          <label className="text-xs font-semibold text-[#102059] uppercase tracking-wider block mb-2">
                            Stock Quantity *
                          </label>
                          <input
                            type="number"
                            value={bundleFormData.bundleStock}
                            onChange={(e) =>
                              setBundleFormData({ ...bundleFormData, bundleStock: e.target.value })
                            }
                            className="w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#102059] focus:border-transparent text-sm"
                            placeholder="0"
                          />
                        </div>
                        <div>
                          <label className="text-xs font-semibold text-[#102059] uppercase tracking-wider block mb-2">
                            Reorder Level *
                          </label>
                          <input
                            type="number"
                            value={bundleFormData.bundleReorderLevel}
                            onChange={(e) =>
                              setBundleFormData({
                                ...bundleFormData,
                                bundleReorderLevel: e.target.value,
                              })
                            }
                            className="w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#102059] focus:border-transparent text-sm"
                            placeholder="0"
                          />
                        </div>
                      </div>
                    </div>
                  </div>

                  <div>
                    <h3 className="text-sm font-semibold text-[#102059] mb-4">
                      Select Products for Bundle *
                    </h3>
                    {registeredProducts.length === 0 ? (
                      <div className="text-center py-8 border border-dashed border-[#E5E7EB] rounded-lg">
                        <Package className="w-12 h-12 text-[#E5E7EB] mx-auto mb-3" />
                        <p className="text-sm text-[#6B7280]">
                          No registered products available. Register products first to create a bundle.
                        </p>
                      </div>
                    ) : (
                      <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                        {registeredProducts.map((product) => (
                          <label
                            key={product.id}
                            className="border border-[#E5E7EB] rounded-lg p-4 cursor-pointer hover:border-[#D3A218] hover:bg-[#FFFBF0] transition-all"
                          >
                            <input
                              type="checkbox"
                              checked={bundleFormData.selectedProducts.includes(product.id)}
                              onChange={() => toggleBundleProduct(product.id)}
                              className="mb-3"
                            />
                            <div className="aspect-square bg-[#F9FAFB] rounded-lg mb-3 overflow-hidden">
                              <img
                                src={product.image}
                                alt={product.productName}
                                className="w-full h-full object-cover"
                              />
                            </div>
                            <h4 className="text-sm font-semibold text-[#102059] mb-1">
                              {product.productName}
                            </h4>
                            <p className="text-xs text-[#6B7280]">{product.category}</p>
                          </label>
                        ))}
                      </div>
                    )}
                  </div>

                  <div>
                    <label className="text-xs font-semibold text-[#102059] uppercase tracking-wider block mb-2">
                      Bundle Description
                    </label>
                    <textarea
                      value={bundleFormData.bundleDescription}
                      onChange={(e) =>
                        setBundleFormData({ ...bundleFormData, bundleDescription: e.target.value })
                      }
                      rows={3}
                      className="w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#102059] focus:border-transparent text-sm resize-none"
                      placeholder="Describe what's included in this bundle and its benefits..."
                    />
                  </div>
                </form>
              </div>
              <div className="flex items-center justify-end gap-3 p-6 border-t border-[#E5E7EB]">
                <button
                  type="button"
                  onClick={closeCreateBundleModal}
                  className="px-6 py-2.5 bg-white border border-[#E5E7EB] text-[#6B7280] rounded-lg hover:bg-[#F9FAFB] transition-colors text-sm font-medium"
                >
                  Cancel
                </button>
                <button
                  type="button"
                  onClick={handleCreateBundle}
                  disabled={!storeBundleUrl}
                  className="px-6 py-2.5 bg-[#D3A218] text-white rounded-lg hover:bg-[#B8900F] transition-colors text-sm font-medium disabled:opacity-50 disabled:cursor-not-allowed"
                >
                  Create Bundle
                </button>
              </div>
            </div>
          </div>
        )}

        {/* Bundle Success Modal */}
        {showBundleSuccessModal && (
          <div className="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
            <div className="bg-white rounded-lg border border-[#E5E7EB] w-full max-w-md p-6">
              <div className="text-center">
                <div className="w-16 h-16 bg-[#FFFBF0] rounded-full flex items-center justify-center mx-auto mb-4">
                  <CheckCircle className="w-10 h-10 text-[#D3A218]" />
                </div>
                <h3 className="text-xl font-bold text-[#102059] mb-2">Bundle Created Successfully</h3>
                <p className="text-sm text-[#6B7280] mb-6">
                  Your product bundle has been created and is now available in your store listings.
                </p>
                <button
                  type="button"
                  onClick={() => setShowBundleSuccessModal(false)}
                  className="w-full px-6 py-2.5 bg-[#D3A218] text-white rounded-lg hover:bg-[#B8900F] transition-colors text-sm font-medium"
                >
                  Back to Product Listing
                </button>
              </div>
            </div>
          </div>
        )}

        {/* Product Detail Modal */}
        {showProductDetailModal && selectedListingDetail && (
          <div className="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
            <div className="bg-white rounded-lg border border-[#E5E7EB] w-full max-w-2xl max-h-[90vh] overflow-hidden flex flex-col">
              <div className="flex items-center justify-between p-6 border-b border-[#E5E7EB] shrink-0">
                <div>
                  <h2 className="text-xl font-bold text-[#102059]">
                    {selectedListingDetail.isBundle ? 'Bundle Details' : 'Product Details'}
                  </h2>
                  <p className="text-sm text-[#6B7280] mt-1">View and manage listing information</p>
                </div>
                <div className="flex items-center gap-2">
                  {canAddListings && !isEditingListing && getListingItemUpdateUrl(selectedListingDetail.id) && (
                    <button
                      type="button"
                      onClick={() => setIsEditingListing(true)}
                      className="p-2 hover:bg-[#F9FAFB] rounded-lg transition-colors"
                      title="Edit"
                    >
                      <Pencil className="w-5 h-5 text-[#102059]" />
                    </button>
                  )}
                  <button
                    type="button"
                    onClick={() => {
                      setShowProductDetailModal(false)
                      setIsEditingListing(false)
                      setSelectedListingDetail(null)
                    }}
                    className="p-2 hover:bg-[#F9FAFB] rounded-lg transition-colors"
                  >
                    <X className="w-5 h-5 text-[#6B7280]" />
                  </button>
                </div>
              </div>

              <div className="flex-1 min-h-0 overflow-y-auto p-6 space-y-6">
                <div>
                  <label className="text-xs font-semibold text-[#102059] uppercase tracking-wider block mb-2">
                    {selectedListingDetail.isBundle ? 'Bundle Name' : 'Product Name'}
                  </label>
                  <input
                    type="text"
                    value={selectedListingDetail.productName}
                    disabled
                    className="w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg bg-[#F9FAFB] text-sm text-[#6B7280] cursor-not-allowed"
                  />
                </div>

                <div>
                  <label className="text-xs font-semibold text-[#102059] uppercase tracking-wider block mb-2">
                    Category
                  </label>
                  <input
                    type="text"
                    value={selectedListingDetail.category}
                    disabled
                    className="w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg bg-[#F9FAFB] text-sm text-[#6B7280] cursor-not-allowed"
                  />
                </div>

                <form id="edit-listing" onSubmit={handleSaveListingEdit}>
                {isEditingListing && editCatalogOptions.length > 0 && (
                  <ListingOptionsFields options={editCatalogOptions} data={editListingFormData} setData={setEditListingFormData} />
                )}
                {!isEditingListing && selectedListingDetail.options.length > 0 && (
                  <SellingOptionDetails listing={selectedListingDetail} />
                )}
                {(isEditingListing ? !editCatalogOptions.length : !selectedListingDetail.options.length) && (
                  <div className="grid grid-cols-3 gap-4">
                    <div>
                      <label className="text-xs font-semibold text-[#102059] uppercase tracking-wider block mb-2">
                        {selectedListingDetail.isBundle ? 'Bundle Price (₱)' : 'Price (₱)'}
                      </label>
                      <input
                        type="number"
                        required min="0" step="0.01"
                        value={isEditingListing ? editListingFormData.price : selectedListingDetail.price}
                        onChange={(e) =>
                          setEditListingFormData({ ...editListingFormData, price: e.target.value })
                        }
                        disabled={!isEditingListing}
                        className={`w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg text-sm ${
                          isEditingListing
                            ? 'focus:outline-none focus:ring-2 focus:ring-[#102059] focus:border-transparent'
                            : 'bg-[#F9FAFB] text-[#6B7280] cursor-not-allowed'
                        }`}
                      />
                    </div>
                    <div>
                      <label className="text-xs font-semibold text-[#102059] uppercase tracking-wider block mb-2">
                        Stock Quantity
                      </label>
                      <input
                        type="number"
                        required min="0"
                        value={isEditingListing ? editListingFormData.stock : selectedListingDetail.stock}
                        onChange={(e) => {
                          const value = e.target.value
                          if (
                            selectedListingDetail.canRestock === false &&
                            Number(value) > Number(selectedListingDetail.stock)
                          ) {
                            return
                          }
                          setEditListingFormData({ ...editListingFormData, stock: value })
                        }}
                        disabled={!isEditingListing}
                        className={`w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg text-sm ${
                          isEditingListing
                            ? 'focus:outline-none focus:ring-2 focus:ring-[#102059] focus:border-transparent'
                            : 'bg-[#F9FAFB] text-[#6B7280] cursor-not-allowed'
                        }`}
                      />
                      {selectedListingDetail.canRestock === false && (
                        <p className="mt-1 text-xs text-[#E20E28]">
                          This product is disabled in the catalog and cannot be restocked.
                        </p>
                    )}
                    </div>
                    <div>
                      <label className="text-xs font-semibold text-[#102059] uppercase tracking-wider block mb-2">
                        Reorder Level
                      </label>
                      <input
                        type="number"
                        required min="0"
                        value={
                          isEditingListing
                            ? editListingFormData.reorderLevel
                            : selectedListingDetail.reorderLevel
                        }
                        onChange={(e) =>
                          setEditListingFormData({ ...editListingFormData, reorderLevel: e.target.value })
                        }
                        disabled={!isEditingListing}
                        className={`w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg text-sm ${
                          isEditingListing
                            ? 'focus:outline-none focus:ring-2 focus:ring-[#102059] focus:border-transparent'
                            : 'bg-[#F9FAFB] text-[#6B7280] cursor-not-allowed'
                        }`}
                      />
                    </div>
                  </div>
                )}

                </form>
                {selectedListingDetail.isBundle && (
                  <div>
                    <label className="text-xs font-semibold text-[#102059] uppercase tracking-wider block mb-2">
                      Products Included
                    </label>
                    {selectedListingDetail.bundleProducts?.length > 0 ? (
                      <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4">
                        {selectedListingDetail.bundleProducts.map((product) => (
                          <div
                            key={product.id}
                            className="border border-[#E5E7EB] rounded-lg p-4 bg-[#F9FAFB]"
                          >
                            <div className="aspect-square bg-white rounded-lg mb-3 overflow-hidden">
                              <img
                                src={product.image}
                                alt={product.productName}
                                className="w-full h-full object-cover"
                              />
                            </div>
                            <h4 className="text-sm font-semibold text-[#102059] mb-1">
                              {product.productName}
                            </h4>
                            {product.brand ? (
                              <p className="text-xs text-[#6B7280] mb-0.5">{product.brand}</p>
                            ) : null}
                            {product.category ? (
                              <p className="text-xs text-[#6B7280]">{product.category}</p>
                            ) : null}
                          </div>
                        ))}
                      </div>
                    ) : (
                      <p className="text-sm text-[#6B7280] py-4 border border-dashed border-[#E5E7EB] rounded-lg text-center px-4">
                        No products are recorded for this bundle. Bundles created before this update, or with
                        only a custom description, do not store included products—create the bundle again to
                        show them here.
                      </p>
                    )}
                  </div>
                )}

                {getEffectiveDiscount(selectedListingDetail) > 0 && (
                  <div className="bg-[#FFF5F5] border border-[#E20E28] rounded-lg p-4">
                    <div className="flex items-start justify-between">
                      <div>
                        <h4 className="text-sm font-semibold text-[#E20E28] mb-1">Active Discount</h4>
                        <p className="text-xs text-[#6B7280]">
                          {getEffectiveDiscount(selectedListingDetail)}% off •{' '}
                          {selectedListingDetail.discountType === 'manual'
                            ? 'Manual deactivation'
                            : `Expires ${new Date(selectedListingDetail.discountExpiration).toLocaleString()}`}
                        </p>
                        <p className="text-sm font-semibold text-[#102059] mt-2">
                          Discounted Price: ₱{getDiscountedPrice(selectedListingDetail).toFixed(2)}
                        </p>
                      </div>
                      {canAddListings && selectedListingDetail.discountType === 'manual' && (
                        <button
                          type="button"
                          onClick={handleRemoveDiscount}
                          className="text-xs font-semibold text-[#E20E28] hover:text-[#B8000F] transition-colors"
                        >
                          Remove
                        </button>
                      )}
                    </div>
                  </div>
                )}
              </div>

              <div className="flex items-center justify-between gap-3 p-6 border-t border-[#E5E7EB] shrink-0">
                <div>
                  {canAddListings && (
                    <button
                      type="button"
                      onClick={() => {
                        setShowDiscountModal(true)
                        setDiscountFormData({
                          discountPercent: selectedListingDetail.discountPercent?.toString() || '',
                          discountType: selectedListingDetail.discountType || 'manual',
                          expirationHours: '',
                        })
                      }}
                      className="px-4 py-2.5 bg-[#E20E28] text-white rounded-lg hover:bg-[#B8000F] transition-colors text-sm font-medium"
                    >
                      {getEffectiveDiscount(selectedListingDetail) > 0 ? 'Edit Discount' : 'Add Discount'}
                    </button>
                  )}
                </div>
                <div className="flex items-center gap-3">
                  {isEditingListing ? (
                    <>
                      <button
                        type="button"
                        onClick={() => handleOpenProductDetail(selectedListingDetail)}
                        className="px-6 py-2.5 bg-white border border-[#E5E7EB] text-[#6B7280] rounded-lg hover:bg-[#F9FAFB] transition-colors text-sm font-medium"
                      >
                        Cancel
                      </button>
                      <button
                        type="submit"
                        form="edit-listing"
                        className="px-6 py-2.5 bg-[#102059] text-white rounded-lg hover:bg-[#244693] transition-colors text-sm font-medium"
                      >
                        Save Changes
                      </button>
                    </>
                  ) : (
                    <button
                      type="button"
                      onClick={() => {
                        setShowProductDetailModal(false)
                        setIsEditingListing(false)
                        setSelectedListingDetail(null)
                      }}
                      className="px-6 py-2.5 bg-[#102059] text-white rounded-lg hover:bg-[#244693] transition-colors text-sm font-medium"
                    >
                      Close
                    </button>
                  )}
                </div>
              </div>
            </div>
          </div>
        )}

        {/* Discount Modal */}
        {showDiscountModal && selectedListingDetail && (
          <div className="fixed inset-0 bg-black/50 flex items-center justify-center z-[60] p-4">
            <div className="bg-white rounded-lg border border-[#E5E7EB] w-full max-w-md">
              <div className="flex items-center justify-between p-6 border-b border-[#E5E7EB]">
                <div>
                  <h2 className="text-xl font-bold text-[#102059]">Manage Discount</h2>
                  <p className="text-sm text-[#6B7280] mt-1">
                    Set pricing discount for {selectedListingDetail.productName}
                  </p>
                </div>
                <button
                  type="button"
                  onClick={() => setShowDiscountModal(false)}
                  className="p-2 hover:bg-[#F9FAFB] rounded-lg transition-colors"
                >
                  <X className="w-5 h-5 text-[#6B7280]" />
                </button>
              </div>

              <div className="p-6 space-y-6">
                <div>
                  <label className="text-xs font-semibold text-[#102059] uppercase tracking-wider block mb-2">
                    Discount Percentage (%)
                  </label>
                  <input
                    type="number"
                    min="0"
                    max="100"
                    value={discountFormData.discountPercent}
                    onChange={(e) =>
                      setDiscountFormData({ ...discountFormData, discountPercent: e.target.value })
                    }
                    className="w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#102059] focus:border-transparent text-sm"
                    placeholder="e.g., 20"
                  />
                  {discountFormData.discountPercent && (
                    <p className="text-xs text-[#6B7280] mt-2">
                      New Price: ₱
                      {(
                        selectedListingDetail.price *
                        (1 - parseFloat(discountFormData.discountPercent || '0') / 100)
                      ).toFixed(2)}
                      <span className="text-[#E20E28] ml-2">
                        (Save ₱
                        {(
                          (selectedListingDetail.price *
                            parseFloat(discountFormData.discountPercent || '0')) /
                          100
                        ).toFixed(2)}
                        )
                      </span>
                    </p>
                  )}
                </div>

                <div>
                  <label className="text-xs font-semibold text-[#102059] uppercase tracking-wider block mb-3">
                    Discount Duration
                  </label>
                  <div className="space-y-3">
                    <label className="flex items-start gap-3 p-4 border border-[#E5E7EB] rounded-lg cursor-pointer hover:bg-[#F9FAFB] transition-colors">
                      <input
                        type="radio"
                        name="discountType"
                        value="manual"
                        checked={discountFormData.discountType === 'manual'}
                        onChange={(e) =>
                          setDiscountFormData({ ...discountFormData, discountType: e.target.value })
                        }
                        className="mt-0.5"
                      />
                      <div className="flex-1">
                        <div className="text-sm font-semibold text-[#102059]">Manual Deactivation</div>
                        <div className="text-xs text-[#6B7280] mt-1">
                          Discount remains active until you manually remove it
                        </div>
                      </div>
                    </label>

                    <label className="flex items-start gap-3 p-4 border border-[#E5E7EB] rounded-lg cursor-pointer hover:bg-[#F9FAFB] transition-colors">
                      <input
                        type="radio"
                        name="discountType"
                        value="timed"
                        checked={discountFormData.discountType === 'timed'}
                        onChange={(e) =>
                          setDiscountFormData({ ...discountFormData, discountType: e.target.value })
                        }
                        className="mt-0.5"
                      />
                      <div className="flex-1">
                        <div className="text-sm font-semibold text-[#102059]">Time-Based</div>
                        <div className="text-xs text-[#6B7280] mt-1">
                          Automatically expires after specified duration
                        </div>
                      </div>
                    </label>
                  </div>
                </div>

                {discountFormData.discountType === 'timed' && (
                  <div>
                    <label className="text-xs font-semibold text-[#102059] uppercase tracking-wider block mb-2">
                      Duration (Hours)
                    </label>
                    <select
                      value={discountFormData.expirationHours}
                      onChange={(e) =>
                        setDiscountFormData({ ...discountFormData, expirationHours: e.target.value })
                      }
                      className="w-full px-4 py-2.5 border border-[#E5E7EB] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#102059] focus:border-transparent text-sm"
                    >
                      <option value="">Select duration</option>
                      <option value="24">24 hours (1 day)</option>
                      <option value="48">48 hours (2 days)</option>
                      <option value="72">72 hours (3 days)</option>
                      <option value="168">168 hours (7 days)</option>
                      <option value="336">336 hours (14 days)</option>
                      <option value="720">720 hours (30 days)</option>
                    </select>
                    {discountFormData.expirationHours && (
                      <p className="text-xs text-[#6B7280] mt-2">
                        Expires:{' '}
                        {new Date(
                          Date.now() +
                            parseInt(discountFormData.expirationHours, 10) * 60 * 60 * 1000
                        ).toLocaleString()}
                      </p>
                    )}
                  </div>
                )}
              </div>

              <div className="flex items-center justify-end gap-3 p-6 border-t border-[#E5E7EB]">
                <button
                  type="button"
                  onClick={() => {
                    setShowDiscountModal(false)
                    setDiscountFormData({
                      discountPercent: '',
                      discountType: 'manual',
                      expirationHours: '',
                    })
                  }}
                  className="px-6 py-2.5 bg-white border border-[#E5E7EB] text-[#6B7280] rounded-lg hover:bg-[#F9FAFB] transition-colors text-sm font-medium"
                >
                  Cancel
                </button>
                <button
                  type="button"
                  onClick={handleApplyDiscount}
                  disabled={
                    !discountFormData.discountPercent ||
                    (discountFormData.discountType === 'timed' && !discountFormData.expirationHours)
                  }
                  className="px-6 py-2.5 bg-[#E20E28] text-white rounded-lg hover:bg-[#B8000F] transition-colors text-sm font-medium disabled:opacity-50 disabled:cursor-not-allowed"
                >
                  Apply Discount
                </button>
              </div>
            </div>
          </div>
        )}

        {/* Remove Vendor Confirmation Modal */}
        {showRemoveVendorConfirmModal && vendorToRemove && (
          <div className="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
            <div className="bg-white rounded-lg p-6 w-[420px] max-w-[90%]">
              <div className="flex items-center justify-between mb-4">
                <h2 className="text-xl font-bold text-[#102059]">Remove Vendor</h2>
                <button
                  className="p-2 text-[#65676B] hover:text-[#102059] transition-colors"
                  onClick={() => {
                    setShowRemoveVendorConfirmModal(false)
                    setVendorToRemove(null)
                  }}
                >
                  <X className="w-4 h-4" />
                </button>
              </div>
              <p className="text-sm text-[#65676B] leading-relaxed">
                This is shown for UI parity. To actually remove vendors, use the vendor management page.
              </p>
              <div className="flex items-center justify-end mt-6 gap-2">
                <button
                  className="px-4 py-2.5 bg-white border border-[#E5E7EB] text-sm font-semibold rounded-lg hover:bg-[#F9FAFB]"
                  onClick={() => {
                    setShowRemoveVendorConfirmModal(false)
                    setVendorToRemove(null)
                  }}
                >
                  Cancel
                </button>
                <button className="px-4 py-2.5 bg-[#E20E28] text-white text-sm font-semibold rounded-lg hover:bg-[#C00D24]" onClick={confirmRemoveVendor}>
                  Confirm
                </button>
              </div>
            </div>
          </div>
        )}
      </div>
    </PageLayout>
  )
}

