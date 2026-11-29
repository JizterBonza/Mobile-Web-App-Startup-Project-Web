import test from 'node:test'
import assert from 'node:assert/strict'
import { reverbConnectionOptions } from '../../resources/js/realtime/options.js'

const production = {
    VITE_REVERB_APP_KEY: 'public-test-key',
    VITE_REVERB_HOST: 'ws-klasmeyt.agrify-connect.com',
    VITE_REVERB_SCHEME: 'https',
    VITE_REVERB_PORT: '443',
}

test('HTTPS uses TLS while retaining the transport type required by Pusher secure strategy', () => {
    const options = reverbConnectionOptions(production)
    assert.equal(options.forceTLS, true)
    assert.equal(options.wssPort, 443)
    assert.ok(options.enabledTransports.includes('ws'))
    assert.ok(!options.enabledTransports.includes('xhr_polling'))
})

test('connection config only copies public fields, including when a secret is mistakenly supplied', () => {
    const options = reverbConnectionOptions({ ...production, REVERB_APP_SECRET: 'test-private-value', VITE_REVERB_APP_SECRET: 'test-private-value' })
    assert.equal(JSON.stringify(options).includes('test-private-value'), false)
    assert.equal(options.key, production.VITE_REVERB_APP_KEY)
})

test('local HTTP is supported and invalid public config fails closed', () => {
    assert.equal(reverbConnectionOptions({ ...production, VITE_REVERB_SCHEME: 'http', VITE_REVERB_PORT: '6001' }).forceTLS, false)
    for (const override of [{ VITE_REVERB_APP_KEY: '' }, { VITE_REVERB_HOST: '' }, { VITE_REVERB_PORT: 'invalid' }, { VITE_REVERB_PORT: '-1' }, { VITE_REVERB_SCHEME: 'ftp' }]) {
        assert.equal(reverbConnectionOptions({ ...production, ...override }), null)
    }
})
