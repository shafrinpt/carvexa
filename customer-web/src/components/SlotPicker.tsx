import dayjs from 'dayjs'
import { CalendarX2 } from 'lucide-react'
import { cn } from '@/lib/cn'
import type { DaySlots } from '@/types'
import { EmptyState, ErrorState, Skeleton } from './ui/Feedback'

export function DateStrip({ value, onChange, days = 14 }: { value: string | null; onChange: (d: string) => void; days?: number }) {
  const list = Array.from({ length: days }, (_, i) => dayjs().add(i, 'day'))
  return (
    <div className="-mx-1 flex gap-2 overflow-x-auto px-1 pb-2">
      {list.map((d) => {
        const key = d.format('YYYY-MM-DD')
        const active = key === value
        return (
          <button key={key} type="button" onClick={() => onChange(key)} className={cn('flex w-16 shrink-0 flex-col items-center rounded-2xl border py-3 transition', active ? 'border-navy-900 bg-navy-900 text-white shadow-lg' : 'border-slate-200 bg-white hover:border-mint-400')}>
            <span className={cn('text-[11px] font-semibold uppercase', active ? 'text-mint-300' : 'text-slate-500')}>{d.format('ddd')}</span>
            <span className="text-xl font-extrabold">{d.format('DD')}</span>
            <span className={cn('text-[11px]', active ? 'text-slate-300' : 'text-slate-400')}>{d.format('MMM')}</span>
          </button>
        )
      })}
    </div>
  )
}

export function SlotGrid({ query, value, onChange }: {
  query: { isPending: boolean; isFetching: boolean; isError: boolean; error: unknown; data?: DaySlots; refetch: () => unknown; fetchStatus: string }
  value: string | null; onChange: (start: string) => void
}) {
  if (query.fetchStatus === 'idle' && !query.data) return <p className="text-sm text-slate-500">Choose a date to see available times.</p>
  if (query.isPending) return <div className="grid grid-cols-3 gap-2 sm:grid-cols-5">{Array.from({ length: 10 }).map((_, i) => <Skeleton key={i} className="h-12" />)}</div>
  if (query.isError || !query.data) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  const d = query.data
  if (!d.is_open) return <EmptyState icon={<CalendarX2 className="h-6 w-6" />} title="We’re closed on this day" text="Please pick another date." />
  if (!d.slots.some((s) => s.is_available)) return <EmptyState icon={<CalendarX2 className="h-6 w-6" />} title="Fully booked" text="All bays are taken for this date. Try another day." />
  return (
    <div className="grid grid-cols-3 gap-2 sm:grid-cols-5">
      {d.slots.map((s) => (
        <button key={s.start} type="button" disabled={!s.is_available} onClick={() => onChange(s.start)} aria-pressed={value === s.start}
          className={cn('rounded-xl border px-2 py-2.5 text-sm font-semibold transition',
            value === s.start ? 'border-mint-400 bg-mint-400 text-navy-900 shadow-glow' : s.is_available ? 'border-slate-200 bg-white hover:border-mint-400' : 'cursor-not-allowed border-slate-100 bg-slate-50 text-slate-300 line-through')}>
          {dayjs(s.start).format('hh:mm A')}
          {s.is_available && s.available_bays <= 1 && value !== s.start && <span className="block text-[10px] font-medium text-amber-600">Last slot</span>}
        </button>
      ))}
    </div>
  )
}
