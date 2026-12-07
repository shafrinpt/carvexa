import { ArrowRight, CalendarDays, Car, ShieldAlert } from 'lucide-react'
import { Link } from 'react-router-dom'
import { useBookings, useInsurance, useVehicles } from '@/api/queries'
import { AccountHeader } from '@/components/layout/AccountLayout'
import { StatusBadge } from '@/components/ui/Badge'
import { ButtonLink } from '@/components/ui/Button'
import { EmptyState, Skeleton } from '@/components/ui/Feedback'
import { dateTime, money } from '@/lib/format'
import { useAppSelector } from '@/store'

export default function Overview() {
  const user = useAppSelector((s) => s.auth.user)!
  const upcoming = useBookings('upcoming', 1)
  const vehicles = useVehicles()
  const insurance = useInsurance()
  const expiring = insurance.data?.policies.filter((p) => p.status === 'active' && (p.days_to_expiry ?? 999) <= 30) ?? []

  return (
    <>
      <AccountHeader title={`Hi, ${user.name.split(' ')[0]} 👋`} text="Here’s what’s happening with your cars." action={<ButtonLink to="/book">Book a service</ButtonLink>} />
      {expiring.map((p) => (
        <Link key={p.id} to="/account/insurance" className="mb-4 flex items-center gap-4 rounded-2xl border border-amber-200 bg-amber-50 p-4">
          <ShieldAlert className="h-6 w-6 shrink-0 text-amber-600" />
          <span className="flex-1 text-sm"><b>{p.insurer_name}</b> policy for {p.vehicle?.registration_number} expires {p.days_to_expiry === 0 ? 'today' : `in ${p.days_to_expiry} days`}.</span>
          <span className="text-sm font-semibold text-amber-700">Renew →</span>
        </Link>
      ))}
      <div className="grid gap-4 sm:grid-cols-3">
        {[
          { Icon: CalendarDays, label: 'Upcoming bookings', val: upcoming.data?.total, to: '/account/bookings' },
          { Icon: Car, label: 'Vehicles', val: vehicles.data?.length, to: '/account/vehicles' },
          { Icon: ShieldAlert, label: 'Active policies', val: insurance.data?.policies.filter((p) => p.status === 'active').length, to: '/account/insurance' },
        ].map(({ Icon, label, val, to }) => (
          <Link key={label} to={to} className="rounded-2xl bg-white p-5 shadow-soft transition hover:shadow-lg">
            <Icon className="h-6 w-6 text-mint-500" />{val === undefined ? <Skeleton className="mt-3 h-8 w-10" /> : <p className="mt-3 text-3xl font-extrabold">{val}</p>}<p className="text-sm text-slate-500">{label}</p>
          </Link>
        ))}
      </div>
      <div className="mt-6 rounded-2xl bg-white p-5 shadow-soft sm:p-6">
        <div className="flex items-center justify-between"><h2 className="font-bold">Upcoming</h2><Link to="/account/bookings" className="text-sm font-semibold text-mint-600">View all</Link></div>
        <div className="mt-4 space-y-3">
          {upcoming.isPending ? [0, 1].map((i) => <Skeleton key={i} className="h-16" />) : !upcoming.data?.data.length ? (
            <EmptyState icon={<CalendarDays className="h-6 w-6" />} title="No upcoming bookings" text="Your next service is just a few taps away." action={<ButtonLink to="/book" size="sm">Book now</ButtonLink>} />
          ) : upcoming.data.data.map((b) => (
            <Link key={b.id} to={`/account/bookings/${b.id}`} className="flex items-center gap-4 rounded-xl border border-slate-100 p-4 hover:border-mint-400">
              <div className="min-w-0 flex-1"><p className="font-semibold">{b.items?.map((i) => i.name).join(', ')}</p><p className="text-sm text-slate-500">{dateTime(b.scheduled_start)} · {b.vehicle?.registration_number}</p></div>
              <div className="text-right"><StatusBadge status={b.status} /><p className="mt-1 text-sm font-bold">{money(b.total_amount)}</p></div>
              <ArrowRight className="h-4 w-4 text-slate-400" />
            </Link>
          ))}
        </div>
      </div>
    </>
  )
}
