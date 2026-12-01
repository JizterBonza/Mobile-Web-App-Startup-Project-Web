import test from 'node:test'
import assert from 'node:assert/strict'
import { createRealtimeClient } from '../../resources/js/realtime/client.js'
import { appendLiveMessage, applyReadReceipt } from '../../resources/js/messaging/shopMessaging.js'

function fixture(options = {}) {
    const transports = []
    const errors = []
    const statuses = []
    const client = createRealtimeClient({
        onError: (error) => errors.push(error),
        onStatus: (status) => statuses.push(status),
        ...options,
        createEcho() {
            const channels = new Map()
            const transport = {
                left: [], disconnected: false,
                connector: { pusher: { connection: {
                    bindings: new Map(),
                    bind(event, callback) { this.bindings.set(event, callback) },
                    unbind(event) { this.bindings.delete(event) },
                } } },
                private(name) {
                    if (!channels.has(name)) channels.set(name, {
                        listeners: new Map(), subscription: { subscribed: true },
                        subscribed(callback) { this.ready = callback },
                        error(callback) { this.failed = callback },
                        subscribe() { this.retries = (this.retries || 0) + 1 },
                        listen(event, callback) {
                            if (!this.listeners.has(event)) this.listeners.set(event, new Set())
                            this.listeners.get(event).add(callback)
                        },
                        stopListening(event, callback) { this.listeners.get(event)?.delete(callback) },
                        emit(event, data) { this.listeners.get(event)?.forEach((callback) => callback(data)) },
                    })
                    return channels.get(name)
                },
                leave(name) { this.left.push(name) },
                disconnect() { this.disconnected = true },
            }
            transports.push(transport)
            return transport
        },
    })
    return { client, transports, errors, statuses }
}

const user = { id: 7, user_type: 'vendor' }

test('guests open no connection; same user shares one connection', () => {
    const { client, transports } = fixture()
    client.setUser(null)
    client.subscribe('App.Models.User.7', {})()
    assert.equal(transports.length, 0)
    client.setUser(user)
    client.setUser({ ...user })
    assert.equal(transports.length, 1)
})

test('unmounting one feature preserves another feature on the same channel', () => {
    const { client, transports } = fixture()
    client.setUser(user)
    let messages = 0
    let notifications = 0
    const a = client.subscribe('App.Models.User.7', { '.message': () => messages++ })
    const b = client.subscribe('App.Models.User.7', { '.notification': () => notifications++ })
    const channel = transports[0].private('App.Models.User.7')
    a()
    channel.emit('.message')
    channel.emit('.notification')
    assert.equal(messages, 0)
    assert.equal(notifications, 1)
    assert.deepEqual(transports[0].left, [])
    b()
    assert.deepEqual(transports[0].left, ['App.Models.User.7'])
})

test('callbacks for the same event are removed individually', () => {
    const { client, transports } = fixture()
    client.setUser(user)
    let calls = 0
    const a = client.subscribe('shop.1', { '.message': () => calls++ })
    client.subscribe('shop.1', { '.message': () => calls++ })
    a()
    transports[0].private('shop.1').emit('.message')
    assert.equal(calls, 1)
})

test('successful subscriptions recover initial state and missed messages after reconnect', () => {
    const { client, transports } = fixture()
    client.setUser(user)
    let recovered = 0
    client.subscribe('shop.1', {}, () => recovered++)
    const channel = transports[0].private('shop.1')
    channel.ready()
    channel.ready()
    client.recover()
    assert.equal(recovered, 3)
    channel.subscription.subscribed = false
    client.recover()
    assert.equal(channel.retries, 1)
})

test('forbidden subscriptions stop retrying and surface sanitized status', () => {
    const { client, transports, errors } = fixture()
    client.setUser(user)
    let recovered = 0
    client.subscribe('shop.2', {}, () => recovered++)
    client.deny('shop.2')
    client.recover()
    assert.equal(recovered, 0)
    assert.deepEqual(transports[0].left, ['shop.2'])
    assert.deepEqual(errors[0], { kind: 'subscription', status: 403 })
})

test('logout and account switching disconnect, unbind, and reject stale cleanup', () => {
    const { client, transports } = fixture()
    client.setUser(user)
    const staleRelease = client.subscribe('shop.1', {})
    const oldChannel = transports[0].private('shop.1')
    client.setUser({ id: 8, user_type: 'vendor' })
    client.subscribe('shop.1', {})
    staleRelease()
    oldChannel.failed({ status: 403 })
    assert.equal(transports[0].disconnected, true)
    assert.equal(transports[0].connector.pusher.connection.bindings.size, 0)
    assert.deepEqual(transports[1].left, [])
    client.setUser(null)
    assert.equal(transports[1].disconnected, true)
})

test('transport errors report status without propagating credentials', () => {
    const { client, transports, errors, statuses } = fixture()
    client.setUser(user)
    const bindings = transports[0].connector.pusher.connection.bindings
    bindings.get('error')({ secret: 'must-not-escape' })
    bindings.get('state_change')({ current: 'unavailable' })
    assert.deepEqual(errors, [{ kind: 'connection' }])
    assert.equal(statuses.at(-1), 'unavailable')
})

test('transient authorization failures retry with a bound and teardown clears timers', () => {
    const timers = new Map()
    let timerId = 0
    const waits = []
    const { client, transports } = fixture({
        delay(callback, wait) { waits.push(wait); timers.set(++timerId, callback); return timerId },
        cancelDelay(timer) { timers.delete(timer) },
    })
    client.setUser(user)
    const release = client.subscribe('shop.1', {})
    for (let i = 0; i < 4; i++) {
        client.authorizationFailed('shop.1', 503)
        const callbacks = [...timers.values()]
        timers.clear()
        callbacks.forEach((callback) => callback())
    }
    assert.deepEqual(waits, [1000, 4000, 10000])
    assert.equal(transports[0].private('shop.1').retries, 3)
    transports[0].private('shop.1').ready()
    client.authorizationFailed('shop.1', 429)
    assert.equal(timers.size, 1)
    release()
    assert.equal(timers.size, 0)
})

test('permanent authorization errors never schedule retry timers', () => {
    const { client } = fixture({ delay() { assert.fail('permanent errors must not retry') } })
    client.setUser(user)
    client.subscribe('shop.1', {})
    for (const status of [401, 403, 419, 422]) client.authorizationFailed('shop.1', status)
})

test('duplicate delivery is idempotent and read receipts preserve newer messages', () => {
    const payload = { message: { id: 1, sender_role: 'customer', sender_user_id: 2, type: 'text', body: 'Hello', created_at: '2026-11-30T00:00:00Z' } }
    const messages = appendLiveMessage([], payload, user)
    assert.equal(appendLiveMessage(messages, payload, user).length, 1)
    const outgoing = [{ id: 2, side: 'outgoing', created_at: '2026-11-30T01:00:00Z', status: 'sent' }]
    assert.equal(applyReadReceipt(outgoing, { reader_role: 'customer', last_read_at: '2026-11-30T00:30:00Z' }, user)[0].status, 'sent')
})
