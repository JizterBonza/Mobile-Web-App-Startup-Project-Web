import { useEffect } from 'react'
import { usePage } from '@inertiajs/react'
import { subscribePrivate } from '../echo'
import { scheduleMessagingReload } from '../messaging/scheduleMessagingReload'

export function useNotificationUpdates() {
    const user = usePage().props.auth?.user
    useEffect(() => {
        if (!user?.id) return undefined
        const refresh = () => scheduleMessagingReload(['headerNotifications'])
        return subscribePrivate(`App.Models.User.${user.id}`, {
            '.notifications.changed': refresh,
        }, refresh)
    }, [user?.id, user?.user_type])
}
