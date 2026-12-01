import { useEffect, useState } from 'react'
import { applyConversationListUpdate, clearConversationUnread } from '../messaging/shopMessaging'
import { subscribePrivate } from '../echo'
import { scheduleMessagingReload } from '../messaging/scheduleMessagingReload'

/**
 * Keep a shop's conversation list in sync with Reverb broadcasts.
 */
export function useShopConversationsList(shopId, initialConversations = [], user, channelPrefix = 'shop') {
    const [conversations, setConversations] = useState(initialConversations)

    useEffect(() => {
        setConversations(initialConversations)
    }, [initialConversations])

    useEffect(() => {
        if (!shopId) return undefined

        const channelName = `${channelPrefix}.${shopId}`
        return subscribePrivate(channelName, {
          '.shop.message.sent': (payload) => {
            setConversations((current) => {
                const { conversations: next } = applyConversationListUpdate(
                    current,
                    payload,
                    user,
                )
                return next
            })
          },
          '.shop.conversation.read': (payload) => {
            if (Number(payload?.reader_user_id) !== Number(user?.id)) return
            setConversations((current) => clearConversationUnread(current, payload.conversation_id))
          },
        }, () => scheduleMessagingReload(['conversations', 'messaging']))
    }, [shopId, channelPrefix, user?.id, user?.user_type])

    return conversations
}
