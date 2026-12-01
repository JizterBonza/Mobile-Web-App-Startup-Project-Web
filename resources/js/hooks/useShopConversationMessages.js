import { useEffect, useState } from 'react'
import { subscribePrivate } from '../echo'
import { scheduleMessagingReload } from '../messaging/scheduleMessagingReload'
import {
    appendLiveMessage,
    applyReadReceipt,
    isCustomerOriginatedMessage,
    isStaffUser,
} from '../messaging/shopMessaging'

/**
 * Keep a conversation thread in sync with Reverb broadcasts.
 */
export function useShopConversationMessages(
    conversationId,
    initialMessages = [],
    user,
    { initialLastSeen = '', readUrl = null } = {},
) {
    const [messages, setMessages] = useState(initialMessages)
    const [lastSeen, setLastSeen] = useState(initialLastSeen)

    useEffect(() => {
        setMessages(initialMessages)
    }, [initialMessages])

    useEffect(() => {
        setLastSeen(initialLastSeen)
    }, [initialLastSeen])

    useEffect(() => {
        if (!conversationId) return undefined

        const channelName = `shop-conversation.${conversationId}`
        return subscribePrivate(channelName, {
          '.shop.message.sent': (payload) => {
            if (Number(payload?.conversation_id) !== Number(conversationId)) return
            setMessages((current) => appendLiveMessage(current, payload, user))
            if (payload?.last_seen) {
                setLastSeen(payload.last_seen)
            }

            const incoming = payload?.message
            const isOwnMessage = Number(incoming?.sender_user_id) === Number(user?.id)
            const shouldMarkRead =
                readUrl &&
                incoming &&
                !isOwnMessage &&
                (isStaffUser(user) ? isCustomerOriginatedMessage(incoming) : true)

            if (shouldMarkRead) {
                window.axios?.post(readUrl).catch(() => {})
            }
          },
          '.shop.conversation.read': (payload) => {
            if (Number(payload?.conversation_id) !== Number(conversationId)) return
            setMessages((current) => applyReadReceipt(current, payload, user))
            if (payload?.reader_role === 'customer' && payload?.last_seen && isStaffUser(user)) {
                setLastSeen(payload.last_seen)
            }
          },
        }, () => scheduleMessagingReload(['messages', 'conversation', 'messaging']))
    }, [conversationId, readUrl, user?.id, user?.user_type])

    return { messages, lastSeen }
}
