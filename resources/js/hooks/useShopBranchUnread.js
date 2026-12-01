import { useEffect } from 'react'
import { scheduleMessagingReload } from '../messaging/scheduleMessagingReload'
import { subscribePrivate } from '../echo'

/**
 * Refresh owner/manager branch unread badges when customer messages arrive.
 */
export function useShopBranchUnread(branches = [], user = null) {
    const shopIdsKey = branches.map((branch) => branch.id).filter(Boolean).join(',')

    useEffect(() => {
        if (!shopIdsKey) return undefined

        const shopIds = shopIdsKey.split(',')
        const channelNames = shopIds.map((shopId) => `shop.${shopId}`)

        const releases = channelNames.map((channelName) => subscribePrivate(channelName, {
            '.shop.message.sent': (payload) => {
                if (
                    payload?.message?.sender_role === 'customer' &&
                    payload?.message?.type !== 'order_update'
                ) {
                    scheduleMessagingReload(['branches'])
                }
            },
            '.shop.conversation.read': (payload) => {
                if (user?.id && Number(payload?.reader_user_id) !== Number(user.id)) return
                scheduleMessagingReload(['branches'])
            },
        }, () => scheduleMessagingReload(['branches', 'messaging'])))

        return () => {
            releases.forEach((release) => release())
        }
    }, [shopIdsKey, user?.id, user?.user_type])
}
