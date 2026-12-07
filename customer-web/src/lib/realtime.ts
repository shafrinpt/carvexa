import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import { API_URL, tokenStore } from './api'

let echo: Echo<'pusher'> | null = null

/** Returns a Laravel Echo client when Pusher is configured, otherwise null (UI falls back to polling). */
export function getEcho(): Echo<'pusher'> | null {
  const key = import.meta.env.VITE_PUSHER_KEY
  if (!key || !tokenStore.get()) return null
  if (!echo) {
    ;(window as unknown as { Pusher: typeof Pusher }).Pusher = Pusher
    echo = new Echo({
      broadcaster: 'pusher', key, cluster: import.meta.env.VITE_PUSHER_CLUSTER ?? 'ap2', forceTLS: true,
      authEndpoint: `${API_URL.replace(/\/v1$/, '')}/broadcasting/auth`,
      auth: { headers: { Authorization: `Bearer ${tokenStore.get()}`, Accept: 'application/json' } },
    })
  }
  return echo
}

export function disconnectEcho() {
  echo?.disconnect()
  echo = null
}
