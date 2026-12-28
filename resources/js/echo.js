import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import axios from 'axios';
import { createRealtimeClient } from './realtime/client';
import { reverbConnectionOptions } from './realtime/options';

window.Pusher = Pusher;
let authorizationGeneration = 0;
let currentIdentity = null;

function createEcho() {
    // Reference individual public variables so Vite never embeds the full env object.
    const options = reverbConnectionOptions({
        VITE_REVERB_APP_KEY: import.meta.env.VITE_REVERB_APP_KEY,
        VITE_REVERB_HOST: import.meta.env.VITE_REVERB_HOST,
        VITE_REVERB_PORT: import.meta.env.VITE_REVERB_PORT,
        VITE_REVERB_SCHEME: import.meta.env.VITE_REVERB_SCHEME,
    });
    if (!options) {
        console.warn('Realtime configuration is incomplete; HTTP workflows remain available.');
        return null;
    }
    window.Echo = new Echo({
        ...options,
        authorizer: (channel) => ({
            authorize: (socketId, callback) => {
                const generation = authorizationGeneration;
                axios
                    .post('/broadcasting/auth', {
                        socket_id: socketId,
                        channel_name: channel.name,
                    })
                    .then((response) => {
                        if (generation !== authorizationGeneration) return callback(new Error('Stale authorization ignored.'));
                        callback(null, response.data);
                    })
                    .catch((error) => {
                        if (generation !== authorizationGeneration) return callback(new Error('Stale authorization ignored.'));
                        const status = error.response?.status;
                        if (status === 403) client.deny(channel.name.replace(/^private-/, ''));
                        else client.authorizationFailed(channel.name.replace(/^private-/, ''), status);
                        if ([401, 419].includes(status) || error.response?.data?.code === 'account_inactive') {
                            stopRealtime();
                            window.dispatchEvent(new Event('realtime:auth-lost'));
                        }
                        // Do not expose full Axios errors (headers and signed data).
                        callback(new Error('Private channel authorization failed.'));
                    })
            },
        }),
    });
    return window.Echo;
}

window.Echo = null;
const client = createRealtimeClient({
    createEcho,
    onError: ({ kind, status }) => console.warn('Realtime unavailable.', { kind, status }),
    onStatus: (status) => window.dispatchEvent(new CustomEvent('realtime:status', { detail: status })),
});

export function setRealtimeUser(user) {
    const identity = user?.id ? `${user.id}:${user.user_type}` : null;
    if (identity !== currentIdentity) authorizationGeneration += 1;
    currentIdentity = identity;
    client.setUser(user);
    window.Echo = client.getEcho();
}
export function refreshWhileDisconnected(refresh) {
    const timer = window.setInterval(() => {
        const connection = client.getEcho()?.connector?.pusher?.connection
        if (document.visibilityState === 'visible' && navigator.onLine && connection?.state !== 'connected') {
            refresh()
        }
    }, 15000)
    return () => window.clearInterval(timer)
}

export const subscribePrivate = (name, handlers, recover) => client.subscribe(name, handlers, recover);
export const recoverRealtime = () => client.recover();
export function stopRealtime() {
    authorizationGeneration += 1;
    currentIdentity = null;
    client.stop();
    window.Echo = null;
}

if (import.meta.hot) import.meta.hot.dispose(stopRealtime);
