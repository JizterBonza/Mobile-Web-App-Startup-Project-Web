export function reverbConnectionOptions(env) {
    const key = env.VITE_REVERB_APP_KEY
    const host = env.VITE_REVERB_HOST
    const scheme = env.VITE_REVERB_SCHEME ?? 'https'
    const port = Number(env.VITE_REVERB_PORT || (scheme === 'https' ? 443 : 80))
    if (!key || !host || !['http', 'https'].includes(scheme) || !Number.isInteger(port) || port < 1 || port > 65535) return null

    return {
        broadcaster: 'reverb',
        key,
        wsHost: host,
        wsPort: port,
        wssPort: port,
        forceTLS: scheme === 'https',
        // Pusher's secure strategy also uses the `ws` transport type.
        // forceTLS selects wss; allowing only `wss` disables that strategy.
        enabledTransports: ['ws', 'wss'],
    }
}
