import { router } from '@inertiajs/react'
import { createReloadScheduler } from '../realtime/reloadScheduler'

const scheduler = createReloadScheduler({ reload: (options) => router.reload(options) })
export const resetMessagingReload = () => scheduler.reset()

/**
 * Coalesce badge and branch refreshes into one Inertia reload.
 * Separate reloads cancel each other.
 */
export const scheduleMessagingReload = (keys) => scheduler.schedule(keys)
