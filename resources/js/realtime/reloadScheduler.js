/** Coalesce updates and cancel stale HTTP responses when navigation changes context. */
export function createReloadScheduler({ reload, delay = (callback) => setTimeout(callback, 400), cancelDelay = clearTimeout }) {
    let pending = new Set()
    let timer = null
    let inFlight = false
    let cancelRequest = null
    let generation = 0

    function reset() {
        generation += 1
        if (timer !== null) cancelDelay(timer)
        timer = null
        pending.clear()
        inFlight = false
        const cancel = cancelRequest
        cancelRequest = null
        cancel?.()
    }

    function schedule(keys) {
        keys.forEach((key) => pending.add(key))
        if (inFlight || timer !== null || pending.size === 0) return
        timer = delay(() => {
            timer = null
            const requestGeneration = generation
            const only = [...pending]
            pending = new Set()
            inFlight = true
            reload({
                only,
                preserveScroll: true,
                preserveState: true,
                onCancelToken: (token) => {
                    if (requestGeneration === generation) cancelRequest = () => token.cancel()
                    else token.cancel()
                },
                onFinish: () => {
                    if (requestGeneration !== generation) return
                    cancelRequest = null
                    inFlight = false
                    schedule([])
                },
            })
        })
    }

    return { schedule, reset }
}
