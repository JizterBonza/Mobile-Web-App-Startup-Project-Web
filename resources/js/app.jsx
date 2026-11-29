import { createRoot } from 'react-dom/client'
import { createInertiaApp, router } from '@inertiajs/react'
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers'
import './bootstrap'
import { setRealtimeUser, recoverRealtime } from './echo'
import { resetMessagingReload } from './messaging/scheduleMessagingReload'

// AdminLTE dependencies will be loaded via CDN in the blade template

const appName = import.meta.env.VITE_APP_NAME || 'Laravel'

createInertiaApp({
  title: (title) => `${title} - ${appName}`,
  resolve: (name) => {
    const pages = import.meta.glob('./Pages/**/*.{jsx,tsx}')
    return resolvePageComponent(`./Pages/${name}.jsx`, pages).catch(() =>
      resolvePageComponent(`./Pages/${name}.tsx`, pages)
    )
  },
  setup({ el, App, props }) {
    let currentUser = props.initialPage.props.auth?.user
    let currentUrl = props.initialPage.url
    setRealtimeUser(currentUser)
    router.on('navigate', (event) => {
      const nextUser = event.detail.page.props.auth?.user
      if (event.detail.page.url !== currentUrl || nextUser?.id !== currentUser?.id) resetMessagingReload()
      currentUser = event.detail.page.props.auth?.user
      currentUrl = event.detail.page.url
      setRealtimeUser(currentUser)
    })
    router.on('start', (event) => {
      const visit = event.detail.visit
      if (`${visit.url.pathname}${visit.url.search}` !== currentUrl || visit.method !== 'get') resetMessagingReload()
    })
    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'visible' && navigator.onLine) recoverRealtime()
    })
    window.addEventListener('online', recoverRealtime)
    window.addEventListener('realtime:auth-lost', () => {
      currentUser = null
      resetMessagingReload()
      router.visit('/login?session_expired=1', { replace: true })
    })
    const root = createRoot(el)
    root.render(<App {...props} />)
  },
  progress: {
    color: '#4B5563',
  },
})
