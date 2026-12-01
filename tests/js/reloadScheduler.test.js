import test from 'node:test'
import assert from 'node:assert/strict'
import { createReloadScheduler } from '../../resources/js/realtime/reloadScheduler.js'

function fixture() {
    const timers = new Map()
    const requests = []
    let id = 0
    let cancellations = 0
    const scheduler = createReloadScheduler({
        delay(callback) { timers.set(++id, callback); return id },
        cancelDelay(timer) { timers.delete(timer) },
        reload(options) {
            requests.push(options)
            options.onCancelToken({ cancel() { cancellations++ } })
        },
    })
    return { scheduler, requests, cancellations: () => cancellations, flush() {
        const callbacks = [...timers.values()]
        timers.clear()
        callbacks.forEach((callback) => callback())
    } }
}

test('bursts coalesce; updates during a request are delivered by the next request', () => {
    const { scheduler, requests, flush } = fixture()
    scheduler.schedule(['messaging'])
    scheduler.schedule(['headerNotifications', 'messaging'])
    flush()
    assert.deepEqual(requests[0].only, ['messaging', 'headerNotifications'])
    scheduler.schedule(['messages'])
    flush()
    assert.equal(requests.length, 1)
    requests[0].onFinish()
    flush()
    assert.deepEqual(requests[1].only, ['messages'])
})

test('navigation cancels pending timers and old responses cannot disrupt new updates', () => {
    const { scheduler, requests, flush, cancellations } = fixture()
    scheduler.schedule(['messages'])
    scheduler.reset()
    flush()
    assert.equal(requests.length, 0)
    scheduler.schedule(['messages'])
    flush()
    scheduler.reset()
    assert.equal(cancellations(), 1)
    scheduler.schedule(['headerNotifications'])
    requests[0].onFinish()
    flush()
    assert.deepEqual(requests[1].only, ['headerNotifications'])
})
