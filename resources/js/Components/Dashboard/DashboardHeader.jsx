import { Fragment, useEffect, useMemo, useRef, useState } from 'react'
import { Link, router, useForm, usePage } from '@inertiajs/react'
import { Bell, ChevronDown, CreditCard, History, LogOut, Map, MapPinned, MessageSquareMore, Package, RefreshCw, Settings, Ship, SlidersHorizontal, Smartphone, Star, Ticket, Truck, Undo2, Wallet, Wrench } from 'lucide-react'
import primaryLogo from '../../../../Logo/Primary Logo.png'
import { useNotificationUpdates } from '../../hooks/useNotificationUpdates'

/**
 * Klasmeyt template: Create Klasmeyt Landing Page (Template) (Copy)/src/app/components/shared/DashboardHeader.tsx
 * Navigation uses Inertia Link + hrefs instead of tab state.
 */

function pathMatchesItem(normalized, item) {
    if (item.exactMatch) {
        return normalized === item.href
    }
    if (item.matchPaths?.length) {
        return item.matchPaths.some(
            (p) => normalized === p || normalized.startsWith(`${p}/`),
        )
    }
    return normalized === item.href || normalized.startsWith(`${item.href}/`)
}

export function getActiveNavId(pathname, items) {
    const normalized = pathname.split('?')[0]
    const matches = items.filter((i) => pathMatchesItem(normalized, i))
    if (!matches.length) {
        return null
    }
    const rank = (i) => Math.max(i.href.length, ...(i.matchPaths ?? []).map((p) => p.length))
    return matches.reduce((a, b) => (rank(a) >= rank(b) ? a : b)).id
}

function formatNotificationTime(iso) {
    if (!iso) return ''
    const diff = Date.now() - new Date(iso).getTime()
    const minutes = Math.round(diff / 60000)
    if (Number.isNaN(minutes) || minutes < 1) return 'Just now'
    if (minutes < 60) return `${minutes} min ago`
    const hours = Math.round(minutes / 60)
    if (hours < 24) return `${hours} hr ago`
    const days = Math.round(hours / 24)
    return `${days} day ago`
}

function initialsFromName(name) {
    if (!name || typeof name !== 'string') {
        return '?'
    }
    const parts = name.trim().split(/\s+/)
    if (parts.length === 1) {
        return parts[0].substring(0, 2).toUpperCase()
    }
    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase()
}

export function DashboardHeader({
    menuToggle = null,
    /** Shown next to the menu toggle when the sidebar is open (e.g. desktop collapse control). */
    sidebarHideToggle = null,
    navigationItems = [],
    dropdownNavItems = [],
    /** When false, only logo and account actions are shown (e.g. vendor dashboard). */
    showNav = true,
    /** Owner managers and vendors: show messaging icon beside notifications. */
    showMessaging = false,
    /** Owner managers, vendors, and shipping partners: reload the current page. */
    showRefresh = false,
    /** When set, messaging icon navigates here instead of opening a dropdown. */
    messagingHref = null,
    notificationCount = 0,
    messageCount = 0,
    userName,
    userEmail,
    userInitials,
}) {
    const { url, props } = usePage()
    useNotificationUpdates()
    const sharedNotifications = props.headerNotifications
    const hasSharedNotifications = Array.isArray(sharedNotifications?.items)
    const liveNotificationCount = hasSharedNotifications
        ? Number(sharedNotifications.unread_count || 0)
        : notificationCount
    const { post } = useForm()
    const [showUserDropdown, setShowUserDropdown] = useState(false)
    const [showNotifications, setShowNotifications] = useState(false)
    const [showMessages, setShowMessages] = useState(false)
    const [refreshing, setRefreshing] = useState(false)
    const activeNavItemRef = useRef(null)

    const activeTab = useMemo(
        () => (showNav && navigationItems.length ? getActiveNavId(url, navigationItems) : null),
        [url, navigationItems, showNav],
    )

    useEffect(() => {
        if (!showNav || !navigationItems.length) return
        // When the header nav overflows, ensure the active pill stays visible.
        if (activeNavItemRef.current?.scrollIntoView) {
            activeNavItemRef.current.scrollIntoView({
                block: 'nearest',
                inline: 'center',
                behavior: 'smooth',
            })
        }
    }, [activeTab, showNav, navigationItems.length])

    const initials = userInitials ?? initialsFromName(userName)

    const handleLogout = (e) => {
        e.preventDefault()
        setShowUserDropdown(false)
        post('/logout')
    }

    const refreshPage = () => {
        if (refreshing) {
            return
        }
        setRefreshing(true)
        router.reload({
            preserveScroll: true,
            onFinish: () => setRefreshing(false),
        })
    }

    return (
        <header className="relative sticky top-0 z-30 border-b border-[#E5E7EB] bg-white">
            <div className="flex items-center justify-between px-4 py-3 sm:px-6">
                <div className="flex min-w-0 flex-shrink-0 items-center gap-2">
                    {menuToggle}
                    <Link className="flex min-w-0 items-center">
                        <img
                            src={primaryLogo}
                            alt="Klasmeyt"
                            className="h-12 w-auto max-w-[min(100%,15rem)] object-contain object-left sm:h-14 sm:max-w-[min(100%,18rem)]"
                        />
                    </Link>
                </div>

                {showNav && navigationItems.length > 0 && (
                    <nav
                        className="absolute left-1/2 hidden -translate-x-1/2 md:flex w-auto max-w-[calc(100vw-20rem)]"
                        style={{ paddingLeft: '0px', paddingRight: '0px' }}
                    >
                        <div
                            className="flex items-center gap-0.5 overflow-x-auto rounded-full border border-[#E5E7EB] p-0.5 backdrop-blur-sm w-auto"
                        >
                            {navigationItems.map((item) => (
                                <Link
                                    key={item.id}
                                    href={item.href}
                                    ref={activeTab === item.id ? activeNavItemRef : null}
                                    className={`whitespace-nowrap rounded-full px-4 py-2 text-sm font-medium transition-all ${
                                        activeTab === item.id
                                            ? 'bg-[#244693] text-white'
                                            : 'bg-transparent text-[#4B5563] hover:text-[#102059]'
                                    }`}
                                    style={{ fontFamily: 'Inter Condensed, sans-serif', backgroundColor: activeTab === item.id ? 'rgb(16, 32, 89)' : 'transparent', color: activeTab === item.id ? 'white' : '#4B5563' }}
                                >
                                    {item.label}
                                </Link>
                            ))}
                        </div>
                    </nav>
                )}

                <div className="flex flex-shrink-0 items-center gap-2 sm:gap-3">
                    {/* <Link
                        href="/"
                        className="hidden shrink-0 text-sm font-medium text-[#6B7280] transition-colors hover:text-[#102059] sm:inline"
                    >
                        Back to site
                    </Link> */}
                    {showRefresh && (
                        <button
                            type="button"
                            onClick={refreshPage}
                            disabled={refreshing}
                            className="inline-flex items-center gap-1.5 rounded-lg px-2 py-1.5 text-sm font-medium text-[#6B7280] transition-colors hover:bg-[#F3F4F6] hover:text-[#102059] disabled:cursor-wait disabled:opacity-70"
                            aria-label="Refresh page"
                            title="Refresh page"
                        >
                            <RefreshCw className={`h-5 w-5 ${refreshing ? 'animate-spin' : ''}`} />
                            <span className="hidden sm:inline" style={{ fontFamily: 'Inter Condensed, sans-serif' }}>
                                {refreshing ? 'Refreshing' : 'Refresh'}
                            </span>
                        </button>
                    )}
                    <button
                        type="button"
                        onClick={() => {
                            setShowNotifications(!showNotifications)
                            setShowMessages(false)
                        }}
                        className="relative rounded-lg p-1.5 text-[#6B7280] transition-colors hover:bg-[#F3F4F6]"
                        aria-label="Notifications"
                    >
                        <Bell className="h-5 w-5" />
                        {liveNotificationCount > 0 && (
                            <span className="absolute -right-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-[#E20E28] px-1 text-[10px] font-bold leading-none text-white">
                                {liveNotificationCount > 9 ? '9+' : liveNotificationCount}
                            </span>
                        )}
                    </button>

                    {showMessaging &&
                        (messagingHref ? (
                            <Link
                                href={messagingHref}
                                className="relative rounded-lg p-1.5 text-[#6B7280] transition-colors hover:bg-[#F3F4F6]"
                                aria-label="Messages"
                            >
                                <MessageSquareMore className="h-5 w-5" />
                                {messageCount > 0 && (
                                    <span className="absolute -right-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-[#E20E28] px-1 text-[10px] font-bold leading-none text-white">
                                        {messageCount > 9 ? '9+' : messageCount}
                                    </span>
                                )}
                            </Link>
                        ) : (
                            <button
                                type="button"
                                onClick={() => {
                                    setShowMessages(!showMessages)
                                    setShowNotifications(false)
                                }}
                                className="relative rounded-lg p-1.5 text-[#6B7280] transition-colors hover:bg-[#F3F4F6]"
                                aria-label="Messages"
                            >
                                <MessageSquareMore className="h-5 w-5" />
                                {messageCount > 0 && (
                                    <span className="absolute -right-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-[#E20E28] px-1 text-[10px] font-bold leading-none text-white">
                                        {messageCount > 9 ? '9+' : messageCount}
                                    </span>
                                )}
                            </button>
                        ))}

                    {showMessaging && (
                        <div className="hidden h-6 w-px bg-[#E5E7EB] sm:block" aria-hidden="true" />
                    )}

                    <div className="relative">
                        <button
                            type="button"
                            onClick={() => setShowUserDropdown(!showUserDropdown)}
                            className="flex items-center gap-2 rounded-lg p-1.5 pr-2 transition-colors hover:bg-[#F3F4F6] sm:pr-3"
                        >
                            <div className="flex h-9 w-9 items-center justify-center rounded-full bg-[#102059] text-sm font-bold text-white">
                                {initials}
                            </div>
                            <div className="hidden flex-col items-start lg:flex">
                                <p
                                    className="text-sm font-bold text-[#1F2937]"
                                    style={{ fontFamily: 'Inter Condensed, sans-serif', marginBottom: '0px' }}
                                >
                                    {userName}
                                </p>
                                <p
                                    className="text-xs text-[#6B7280]"
                                    style={{ fontFamily: 'Inter Condensed, sans-serif', marginBottom: '0px' }}
                                >
                                    {userEmail}
                                </p>
                            </div>
                            <ChevronDown className="hidden h-4 w-4 text-[#6B7280] lg:block" />
                        </button>

                        {showUserDropdown && (
                            <>
                                <button
                                    type="button"
                                    className="fixed inset-0 z-10 cursor-default bg-transparent"
                                    aria-label="Close menu"
                                    onClick={() => setShowUserDropdown(false)}
                                />
                                <div className="absolute right-0 z-20 mt-2 max-h-[calc(100dvh-5.5rem)] w-56 overflow-y-auto overscroll-contain rounded-lg border border-[#E5E7EB] bg-white">
                                    {dropdownNavItems.map((item, index) => (
                                        <Fragment key={item.id ?? item.href ?? item.label}>
                                            {index > 0 && <div className="border-t border-[#E5E7EB]" />}
                                            {item.disabled ? (
                                                <button
                                                    type="button"
                                                    disabled
                                                    aria-disabled="true"
                                                    className="flex w-full cursor-not-allowed items-center gap-3 px-4 py-3 text-left text-sm text-[#9CA3AF]"
                                                    style={{ fontFamily: 'Inter Condensed, sans-serif' }}
                                                >
                                                    <item.Icon className="h-4 w-4 text-[#9CA3AF]" />
                                                    {item.label}
                                                </button>
                                            ) : (
                                                <Link
                                                    href={item.href}
                                                    onClick={() => setShowUserDropdown(false)}
                                                    className="flex w-full items-center gap-3 px-4 py-3 text-sm text-[#1F2937] transition-colors hover:bg-[#F3F4F6]"
                                                    style={{ fontFamily: 'Inter Condensed, sans-serif' }}
                                                >
                                                    <item.Icon className="h-4 w-4 text-[#6B7280]" />
                                                    {item.label}
                                                </Link>
                                            )}
                                        </Fragment>
                                    ))}
                                    {dropdownNavItems.length > 0 && <div className="border-t border-[#E5E7EB]" />}
                                    <Link
                                        href="/settings"
                                        onClick={() => setShowUserDropdown(false)}
                                        className="flex w-full items-center gap-3 px-4 py-3 text-sm text-[#1F2937] transition-colors hover:bg-[#F3F4F6]"
                                        style={{ fontFamily: 'Inter Condensed, sans-serif' }}
                                    >
                                        <Settings className="h-4 w-4 text-[#6B7280]" />
                                        Security Settings
                                    </Link>
                                    <div className="border-t border-[#E5E7EB]" />
                                    <button
                                        type="button"
                                        onClick={handleLogout}
                                        className="flex w-full items-center gap-3 px-4 py-3 text-left text-sm text-[#E20E28] transition-colors hover:bg-[#FEE2E2]"
                                        style={{ fontFamily: 'Inter Condensed, sans-serif' }}
                                    >
                                        <LogOut className="h-4 w-4" />
                                        Logout
                                    </button>
                                </div>
                            </>
                        )}
                    </div>
                </div>
            </div>

            {showNotifications && (
                <>
                    <button
                        type="button"
                        className="fixed inset-0 z-10 cursor-default bg-transparent"
                        aria-label="Close notifications"
                        onClick={() => setShowNotifications(false)}
                    />
                    <div className="absolute right-4 top-14 z-20 w-80 overflow-hidden rounded-lg border border-[#E5E7EB] bg-white shadow-lg sm:right-6 sm:top-16">
                        <div className="border-b border-[#E5E7EB] p-4">
                            <h3
                                className="text-sm font-bold uppercase tracking-wide text-[#102059]"
                                style={{ fontFamily: 'Inter Condensed, sans-serif' }}
                            >
                                Notifications
                            </h3>
                        </div>
                        <div className="max-h-80 overflow-y-auto">
                            {hasSharedNotifications ? (
                                sharedNotifications.items.length > 0 ? (
                                    <div className="divide-y divide-[#E5E7EB]">
                                        {sharedNotifications.items.map((item) => (
                                            <button
                                                key={item.id}
                                                type="button"
                                                onClick={() => {
                                                    setShowNotifications(false)
                                                    router.post(`/dashboard/notifications/${item.id}/open`, {}, { preserveState: false })
                                                }}
                                                className="block w-full p-4 text-left transition-colors hover:bg-[#F9FAFB]"
                                            >
                                                <p className="mb-1 text-sm font-semibold text-[#102059]">
                                                    {item.title}
                                                </p>
                                                <p className="line-clamp-2 text-xs text-[#4B5563]">{item.message}</p>
                                                <p className="mt-1 text-xs text-[#6B7280]">
                                                    {formatNotificationTime(item.created_at)}
                                                </p>
                                            </button>
                                        ))}
                                    </div>
                                ) : (
                                    <div className="p-8 text-center">
                                        <p className="text-sm text-[#6B7280]">No new notifications</p>
                                    </div>
                                )
                            ) : notificationCount > 0 ? (
                                <div className="divide-y divide-[#E5E7EB]">
                                    {Array.from({ length: Math.min(notificationCount, 10) }).map((_, index) => (
                                        <div key={index} className="p-4 transition-colors hover:bg-[#F9FAFB]">
                                            <p className="mb-1 text-sm font-semibold text-[#102059]">
                                                New activity {index + 1}
                                            </p>
                                            <p className="text-xs text-[#6B7280]">
                                                {index === 0 ? 'Just now' : `${index * 5} mins ago`}
                                            </p>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <div className="p-8 text-center">
                                    <p className="text-sm text-[#6B7280]">No new notifications</p>
                                </div>
                            )}
                        </div>
                    </div>
                </>
            )}

            {showMessaging && showMessages && (
                <>
                    <button
                        type="button"
                        className="fixed inset-0 z-10 cursor-default bg-transparent"
                        aria-label="Close messages"
                        onClick={() => setShowMessages(false)}
                    />
                    <div className="absolute right-4 top-14 z-20 w-80 overflow-hidden rounded-lg border border-[#E5E7EB] bg-white shadow-lg sm:right-6 sm:top-16">
                        <div className="border-b border-[#E5E7EB] p-4">
                            <h3
                                className="text-sm font-bold uppercase tracking-wide text-[#102059]"
                                style={{ fontFamily: 'Inter Condensed, sans-serif' }}
                            >
                                Messages
                            </h3>
                        </div>
                        <div className="max-h-80 overflow-y-auto">
                            {messageCount > 0 ? (
                                <div className="divide-y divide-[#E5E7EB]">
                                    {Array.from({ length: Math.min(messageCount, 10) }).map((_, index) => (
                                        <div key={index} className="p-4 transition-colors hover:bg-[#F9FAFB]">
                                            <p className="mb-1 text-sm font-semibold text-[#102059]">
                                                New message {index + 1}
                                            </p>
                                            <p className="text-xs text-[#6B7280]">
                                                {index === 0 ? 'Just now' : `${index * 5} mins ago`}
                                            </p>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <div className="p-8 text-center">
                                    <p className="text-sm text-[#6B7280]">No new messages</p>
                                </div>
                            )}
                        </div>
                    </div>
                </>
            )}
        </header>
    )
}

/** Matches SuperAdminDashboard.tsx navigationItems, wired to Laravel routes. */
export const SUPER_ADMIN_HEADER_NAV = [
    { label: 'Dashboard', id: 'dashboard', href: '/dashboard/super-admin', exactMatch: true },
    { label: 'Accounts', id: 'accounts', href: '/dashboard/super-admin/users' },
    { label: 'Agrivets', id: 'agrivets', href: '/dashboard/super-admin/agrivets' },
    { label: 'Farms', id: 'farms', href: '/dashboard/super-admin/farms' },
    {
        label: 'Products',
        id: 'products',
        href: '/dashboard/super-admin/products',
        matchPaths: [
            '/dashboard/super-admin/products',
            '/dashboard/super-admin/categories',
            '/dashboard/super-admin/sub-categories',
        ],
    },
    { label: 'Gamefowls', id: 'gamefowls', href: '/dashboard/super-admin/gamefowls' },
    { label: 'Klasrum', id: 'klasrum', href: '/klasrum' },
    { label: 'Support', id: 'support', href: '/dashboard/super-admin/support' },
]

export const SUPER_ADMIN_DROPDOWN_NAV = [
    { label: 'Logistics Coordination', href: '/dashboard/super-admin/logistics', Icon: Package },
    { label: 'Featured Section', href: '/dashboard/super-admin/featured', Icon: Star },
    { label: 'Shipping Partners', href: '/dashboard/super-admin/shipping-partners', Icon: Ship },
    { label: 'Activity Logs', href: '/dashboard/super-admin/activity-logs', Icon: History },
    { label: 'Refunds', href: '/dashboard/super-admin/refunds', Icon: Undo2 },
    { label: 'Payout Records', href: '/dashboard/super-admin/payout-records', Icon: Wallet },
    { label: 'Vouchers', href: '/dashboard/super-admin/vouchers', Icon: Ticket },
    { label: 'Payment Methods', href: '/dashboard/super-admin/payment-methods', Icon: CreditCard },
    { label: 'Contact Messages', href: '/dashboard/super-admin/contact-messages', Icon: MessageSquareMore },
    { label: 'Delivery Methods', href: '/dashboard/super-admin/delivery-methods', Icon: Truck },
    { label: 'Delivery Revenue Settings', href: '/dashboard/super-admin/delivery-revenue-settings', Icon: SlidersHorizontal },
    { label: 'Districts', href: '/dashboard/super-admin/districts', Icon: MapPinned },
    { label: 'Zones', href: '/dashboard/super-admin/zones', Icon: Map },
    { label: 'APK Management', id: 'apk-management', href: '/dashboard/super-admin/apk-management', Icon: Smartphone },
    { label: 'Mobile Maintenance', id: 'mobile-maintenance', href: '/dashboard/super-admin/mobile-maintenance', Icon: Wrench },
]

export const ADMIN_HEADER_NAV = [
    { label: 'Dashboard', id: 'dashboard', href: '/dashboard/admin', exactMatch: true },
    { label: 'Accounts', id: 'accounts', href: '/dashboard/admin/users' },
    { label: 'Agrivets', id: 'agrivets', href: '/dashboard/admin/agrivets' },
    { label: 'Farms', id: 'farms', href: '/dashboard/admin/farms' },
    {
        label: 'Products',
        id: 'products',
        href: '/dashboard/admin/products',
        matchPaths: [
            '/dashboard/admin/products',
            '/dashboard/admin/categories',
            '/dashboard/admin/sub-categories',
        ],
    },
    { label: 'Gamefowls', id: 'gamefowls', href: '/dashboard/admin/gamefowls' },
    { label: 'Klasrum', id: 'klasrum', href: '/klasrum' },
    { label: 'Support', id: 'support', href: '/dashboard/admin/support' },
]

export const ADMIN_DROPDOWN_NAV = [
    { label: 'Logistics Coordination', href: '/dashboard/admin/logistics', Icon: Package },
    { label: 'Featured Section', href: '/dashboard/admin/featured', Icon: Star },
    { label: 'Shipping Partners', href: '/dashboard/admin/shipping-partners', Icon: Ship },
    { label: 'Activity Logs', href: '/dashboard/admin/activity-logs', Icon: History },
    { label: 'Refunds', href: '/dashboard/admin/refunds', Icon: Undo2 },
    { label: 'Payout Records', href: '/dashboard/admin/payout-records', Icon: Wallet },
    { label: 'Vouchers', href: '/dashboard/admin/vouchers', Icon: Ticket },
    { label: 'Payment Methods', href: '/dashboard/admin/payment-methods', Icon: CreditCard },
    { label: 'Contact Messages', href: '/dashboard/admin/contact-messages', Icon: MessageSquareMore },
    { label: 'Delivery Methods', href: '/dashboard/admin/delivery-methods', Icon: Truck },
    { label: 'Delivery Revenue Settings', href: '/dashboard/admin/delivery-revenue-settings', Icon: SlidersHorizontal },
    { label: 'Districts', href: '/dashboard/admin/districts', Icon: MapPinned },
    { label: 'Zones', href: '/dashboard/admin/zones', Icon: Map },
]

export const OWNER_MANAGER_DROPDOWN_NAV = [
    { label: 'Payout Records', href: '/dashboard/owner-manager/payout-records', Icon: Wallet },
]

export const VENDOR_DROPDOWN_NAV = [
    { label: 'Payout Records', href: '/dashboard/vendor/payout-records', Icon: Wallet },
]
