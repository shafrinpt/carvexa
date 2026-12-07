import dayjs from 'dayjs'
import relativeTime from 'dayjs/plugin/relativeTime'

dayjs.extend(relativeTime)

const inr = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 2, minimumFractionDigits: 0 })

export const money = (v: number | string | null | undefined) => inr.format(Number(v ?? 0))
export const date = (v?: string | null, f = 'DD MMM YYYY') => (v ? dayjs(v).format(f) : '—')
export const dateTime = (v?: string | null) => (v ? dayjs(v).format('ddd, DD MMM YYYY · hh:mm A') : '—')
export const time = (v?: string | null) => (v ? dayjs(v).format('hh:mm A') : '—')
export const fromNow = (v?: string | null) => (v ? dayjs(v).fromNow() : '')
export const minutes = (m: number) => (m >= 60 ? `${Math.floor(m / 60)}h${m % 60 ? ` ${m % 60}m` : ''}` : `${m} min`)
export const titleCase = (s?: string | null) => (s ?? '').replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase())
