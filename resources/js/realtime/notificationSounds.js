import { subscribePrivate } from '../echo'

export function createNotificationSounds() {
    let audio
    let subscriptionKey
    let releases = []
    const heard = new Set()

    // Browsers require a user gesture before a page can play audio.
    const enableAudio = (event) => {
        const AudioContext = window.AudioContext || window.webkitAudioContext
        if (!event.isTrusted || !AudioContext) return

        try {
            audio ??= new AudioContext()
            if (audio.state === 'running') return
            audio.resume().catch(() => {})
        } catch {
            // Notification delivery continues if audio is unavailable.
        }
    }
    window.addEventListener('click', enableAudio, { capture: true })
    window.addEventListener('keydown', enableAudio, { capture: true })

    const play = (key, frequencies) => {
        if (heard.has(key)) return
        heard.add(key)
        if (heard.size > 100) heard.delete(heard.values().next().value)
        if (audio?.state !== 'running') return

        frequencies.forEach((frequency, index) => {
            const start = audio.currentTime + index * 0.30
            const end = start + 0.45
            const tone = audio.createOscillator()
            const volume = audio.createGain()

            tone.frequency.value = frequency
            volume.gain.setValueAtTime(0, start)
            volume.gain.linearRampToValueAtTime(0.36, start + 0.02)
            volume.gain.exponentialRampToValueAtTime(0.001, end)

            tone.connect(volume)
            volume.connect(audio.destination)
            tone.start(start)
            tone.stop(end)
            tone.onended = () => {
                tone.disconnect()
                volume.disconnect()
            }
        })
    }

    return {
        subscribe(user, orderChannels = []) {
            const key = JSON.stringify([user?.id, user?.user_type, orderChannels])
            if (key === subscriptionKey) return
            subscriptionKey = key
            releases.forEach((release) => release())
            releases = []
            if (!user?.id) {
                heard.clear()
                return
            }

            releases.push(subscribePrivate(`App.Models.User.${user.id}`, {
                '.shop.message.sent': ({ message }) => {
                    if (message?.id && Number(message.sender_user_id) !== Number(user.id)) {
                        play(`message:${user.id}:${message.id}`, [740])
                    }
                },
            }))
            for (const channel of orderChannels) {
                releases.push(subscribePrivate(channel, {
                    '.orders.changed': ({ new_order_id }) => {
                        if (new_order_id) play(`order:${user.id}:${new_order_id}`, [520, 780])
                    },
                }))
            }
        },
    }
}
