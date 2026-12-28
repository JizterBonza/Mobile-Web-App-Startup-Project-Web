import { useEffect } from 'react'
import { usePage } from '@inertiajs/react'
import { subscribePrivate, refreshWhileDisconnected } from '../echo'
import { scheduleMessagingReload } from '../messaging/scheduleMessagingReload'

export function useNotificationUpdates() {
    const user = usePage().props.auth?.user
    useEffect(() => {
        if (!user?.id) return undefined
        const refresh = () => scheduleMessagingReload(['headerNotifications'])
        const release = subscribePrivate(`App.Models.User.${user.id}`, {
            '.notifications.changed': refresh,
        }, refresh)
        const stop = refreshWhileDisconnected(refresh)
        return () => { stop(); release() }
    }, [user?.id, user?.user_type])
}
