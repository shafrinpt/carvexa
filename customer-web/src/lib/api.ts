import axios, { AxiosError } from 'axios'

export const API_URL = import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api/v1'
const TOKEN_KEY = 'carvexa.token'

export const tokenStore = {
  get: () => localStorage.getItem(TOKEN_KEY),
  set: (t: string) => localStorage.setItem(TOKEN_KEY, t),
  clear: () => localStorage.removeItem(TOKEN_KEY),
}

export const api = axios.create({ baseURL: API_URL, headers: { Accept: 'application/json' }, timeout: 30000 })

api.interceptors.request.use((config) => {
  const token = tokenStore.get()
  if (token) config.headers.Authorization = `Bearer ${token}`
  return config
})

let onUnauthorized: (() => void) | null = null
export const setUnauthorizedHandler = (fn: () => void) => { onUnauthorized = fn }

api.interceptors.response.use(
  (r) => r,
  (error: AxiosError) => {
    if (error.response?.status === 401 && tokenStore.get()) {
      tokenStore.clear()
      onUnauthorized?.()
    }
    return Promise.reject(error)
  },
)

export interface ApiErrorShape { message: string; code?: string; errors?: Record<string, string[]>; status?: number }

/** Normalises Laravel validation/business errors into a single shape for UI. */
export function apiError(err: unknown): ApiErrorShape {
  if (axios.isAxiosError(err)) {
    const data = err.response?.data as Partial<ApiErrorShape> | undefined
    if (!err.response) return { message: 'Cannot reach Carvexa right now. Check your connection and try again.' }
    return {
      message: data?.message || (err.response.status >= 500 ? 'Something went wrong on our side. Please try again.' : 'Request failed.'),
      code: data?.code,
      errors: data?.errors,
      status: err.response.status,
    }
  }
  return { message: err instanceof Error ? err.message : 'Unexpected error' }
}

/** Downloads a protected file (invoice, private document) using the bearer token. */
export async function downloadFile(url: string, fallbackName: string) {
  const res = await api.get(url, { responseType: 'blob', baseURL: url.startsWith('http') ? '' : API_URL })
  const disposition = String(res.headers['content-disposition'] ?? '')
  const name = /filename="?([^";]+)"?/.exec(disposition)?.[1] ?? fallbackName
  const href = URL.createObjectURL(res.data as Blob)
  const a = Object.assign(document.createElement('a'), { href, download: name })
  document.body.appendChild(a)
  a.click()
  a.remove()
  setTimeout(() => URL.revokeObjectURL(href), 1000)
}
