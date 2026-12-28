import { useEffect } from 'react'
import { usePage } from '@inertiajs/react'
import { subscribePrivate, refreshWhileDisconnected } from '../echo'
import { scheduleMessagingReload } from '../messaging/scheduleMessagingReload'

export function useOrderUpdates(channels, props = ['orders']) {
    const userId = usePage().props.auth?.user?.id
    const channelKey = channels.filter(Boolean).join(',')
    const propKey = props.join(',')

    useEffect(() => {
        if (!userId || !channelKey) return undefined

        const refresh = () => scheduleMessagingReload(propKey.split(','))
        const releases = channelKey.split(',').map((channel) =>
            subscribePrivate(channel, { '.orders.changed': refresh }, refresh),
        )
        const stop = refreshWhileDisconnected(refresh)
        return () => {
            stop()
            releases.forEach((release) => release())
        }
    }, [userId, channelKey, propKey])
}
