/** Shared channel ownership, independent of React and the transport implementation. */
export function createRealtimeClient({ createEcho, onError = () => {}, onStatus = () => {}, delay = setTimeout, cancelDelay = clearTimeout }) {
    let echo = null
    let identity = null
    let connection = null
    const channels = new Map()
    const stateChanged = ({ current }) => onStatus(current)
    const connectionError = () => onError({ kind: 'connection' })

    function stop() {
        if (connection) {
            connection.unbind('state_change', stateChanged)
            connection.unbind('error', connectionError)
        }
        channels.forEach((entry, name) => {
            if (entry.retryTimer !== null) cancelDelay(entry.retryTimer)
            entry.consumers.forEach(({ handlers }) => {
                Object.entries(handlers).forEach(([event, callback]) => entry.channel.stopListening(event, callback))
            })
            entry.consumers.clear()
            echo?.leave(name)
        })
        channels.clear()
        echo?.disconnect()
        echo = null
        connection = null
        identity = null
        onStatus('disconnected')
    }

    return {
        setUser(user) {
            const next = user?.id ? `${user.id}:${user.user_type}` : null
            if (next === identity) return
            stop()
            identity = next
            if (!next) return
            try {
                echo = createEcho()
                connection = echo?.connector?.pusher?.connection
                connection?.bind('state_change', stateChanged)
                connection?.bind('error', connectionError)
            } catch {
                onError({ kind: 'configuration' })
            }
        },
        subscribe(name, handlers, recover = () => {}) {
            if (!echo) return () => {}
            let entry = channels.get(name)
            if (!entry) {
                const channel = echo.private(name)
                entry = { channel, consumers: new Set(), denied: false, retryTimer: null, retries: 0 }
                channels.set(name, entry)
                channel.subscribed(() => {
                    if (channels.get(name) !== entry) return
                    if (entry.retryTimer !== null) cancelDelay(entry.retryTimer)
                    entry.retryTimer = null
                    entry.retries = 0
                    entry.consumers.forEach((consumer) => consumer.recover())
                })
                channel.error((error) => {
                    if (channels.get(name) !== entry) return
                    if (error?.status === 403) {
                        entry.denied = true
                        echo?.leave(name)
                    }
                    onError({ kind: 'subscription', status: error?.status })
                })
            }
            if (entry.denied) return () => {}
            const consumer = { recover, handlers }
            entry.consumers.add(consumer)
            Object.entries(handlers).forEach(([event, callback]) => entry.channel.listen(event, callback))
            return () => {
                // An old page's cleanup must never leave a new user's subscription.
                if (channels.get(name) !== entry) return
                Object.entries(handlers).forEach(([event, callback]) => entry.channel.stopListening(event, callback))
                entry.consumers.delete(consumer)
                if (entry.consumers.size === 0) {
                    if (entry.retryTimer !== null) cancelDelay(entry.retryTimer)
                    echo?.leave(name)
                    channels.delete(name)
                }
            }
        },
        recover() {
            channels.forEach((entry) => {
                if (!entry.denied) {
                    if (entry.retryTimer !== null) cancelDelay(entry.retryTimer)
                    entry.retryTimer = null
                    // Pusher retries transport failures. A failed auth HTTP request
                    // also needs a subscription retry when the user returns online.
                    if (entry.channel.subscription?.subscribed === false) entry.channel.subscribe()
                    entry.consumers.forEach((consumer) => consumer.recover())
                }
            })
        },
        deny(name) {
            const entry = channels.get(name)
            if (entry) {
                entry.denied = true
                if (entry.retryTimer !== null) cancelDelay(entry.retryTimer)
                entry.retryTimer = null
                echo?.leave(name)
                onError({ kind: 'subscription', status: 403 })
            }
        },
        authorizationFailed(name, status) {
            const entry = channels.get(name)
            const waits = [1000, 4000, 10000]
            if (!entry || entry.denied || entry.retryTimer !== null || entry.retries >= waits.length) return
            if (status && status !== 429 && status < 500) return
            entry.retryTimer = delay(() => {
                entry.retryTimer = null
                if (channels.get(name) === entry && !entry.denied) entry.channel.subscribe()
            }, waits[entry.retries++])
        },
        getEcho: () => echo,
        stop,
    }
}
