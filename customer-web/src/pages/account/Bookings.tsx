import { CalendarDays } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useBookings } from '@/api/queries'
import { AccountHeader } from '@/components/layout/AccountLayout'
import { StatusBadge } from '@/components/ui/Badge'
import { Button, ButtonLink } from '@/components/ui/Button'
import { EmptyState, ErrorState, Skeleton } from '@/components/ui/Feedback'
import { cn } from '@/lib/cn'
import { dateTime, money } from '@/lib/format'

const tabs = [['upcoming', 'Upcoming'], ['past', 'Service history'], ['cancelled', 'Cancelled'], ['all', 'All']] as const

export default function Bookings() {
  const [tab, setTab] = useState<string>('upcoming')
  const [page, setPage] = useState(1)
  const q = useBookings(tab, page)
  return (
    <>
      <AccountHeader title="My bookings" text="Track, reschedule, pay and download invoices." action={<ButtonLink to="/book">New booking</ButtonLink>} />
      <div className="mb-4 flex gap-1 overflow-x-auto rounded-xl bg-white p-1 shadow-soft">
        {tabs.map(([k, l]) => <button key={k} onClick={() => { setTab(k); setPage(1) }} className={cn('shrink-0 rounded-lg px-4 py-2 text-sm font-semibold', tab === k ? 'bg-navy-900 text-white' : 'text-slate-600 hover:bg-slate-50')}>{l}</button>)}
      </div>
      {q.isError ? <ErrorState error={q.error} onRetry={() => q.refetch()} /> : q.isPending ? <div className="space-y-3">{[0, 1, 2].map((i) => <Skeleton key={i} className="h-24" />)}</div> : !q.data.data.length ? (
        <EmptyState icon={<CalendarDays className="h-6 w-6" />} title="Nothing here yet" text={tab === 'past' ? 'Completed services will appear here with invoices.' : undefined} action={<ButtonLink to="/book" size="sm">Book a service</ButtonLink>} />
      ) : (
        <div className={cn('space-y-3', q.isFetching && 'opacity-60')}>
          {q.data.data.map((b) => (
            <Link key={b.id} to={`/account/bookings/${b.id}`} className="block rounded-2xl bg-white p-5 shadow-soft transition hover:shadow-lg">
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0"><p className="text-xs font-semibold text-slate-400">{b.reference}</p><p className="mt-0.5 font-bold">{b.items?.map((i) => i.name).join(', ')}</p>
                  <p className="mt-1 text-sm text-slate-500">{dateTime(b.scheduled_start)} · {b.vehicle?.make} {b.vehicle?.model} ({b.vehicle?.registration_number})</p></div>
                <div className="text-right"><div className="flex gap-1.5"><StatusBadge status={b.status} /><StatusBadge status={b.payment_status} /></div><p className="mt-2 text-lg font-extrabold">{money(b.total_amount)}</p></div>
              </div>
            </Link>
          ))}
          {q.data.last_page > 1 && <div className="flex justify-center gap-2 pt-2"><Button size="sm" variant="outline" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>Previous</Button><Button size="sm" variant="outline" disabled={page >= q.data.last_page} onClick={() => setPage((p) => p + 1)}>Next</Button></div>}
        </div>
      )}
    </>
  )
}
