import { Bell, CalendarDays, Car, LayoutDashboard, LogOut, ShieldCheck, Star, UserRound } from 'lucide-react'
import { NavLink, Outlet, useNavigate } from 'react-router-dom'
import { api } from '@/lib/api'
import { cn } from '@/lib/cn'
import { signedOut } from '@/store/authSlice'
import { useAppDispatch, useAppSelector } from '@/store'

const items = [
  ['/account', 'Overview', LayoutDashboard],
  ['/account/bookings', 'My bookings', CalendarDays],
  ['/account/vehicles', 'My vehicles', Car],
  ['/account/insurance', 'Insurance', ShieldCheck],
  ['/account/reviews', 'My reviews', Star],
  ['/account/notifications', 'Notifications', Bell],
  ['/account/profile', 'Profile & security', UserRound],
] as const

export function AccountLayout() {
  const user = useAppSelector((s) => s.auth.user)!
  const dispatch = useAppDispatch()
  const navigate = useNavigate()

  return (
    <div className="min-h-screen bg-surface pb-16 pt-24">
      <div className="container-x grid gap-6 lg:grid-cols-[260px_1fr]">
        <aside className="lg:sticky lg:top-24 lg:self-start">
          <div className="rounded-2xl bg-navy-900 p-5 text-white">
            <div className="flex items-center gap-3">
              <span className="grid h-11 w-11 place-items-center rounded-full bg-mint-400 text-lg font-bold text-navy-900">{user.name.charAt(0)}</span>
              <div className="min-w-0"><p className="truncate font-semibold">{user.name}</p><p className="truncate text-xs text-slate-400">{user.email}</p></div>
            </div>
          </div>
          <nav className="mt-3 flex gap-1 overflow-x-auto rounded-2xl bg-white p-2 shadow-soft lg:flex-col">
            {items.map(([to, label, Icon]) => (
              <NavLink key={to} to={to} end={to === '/account'} className={({ isActive }) => cn('flex shrink-0 items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition', isActive ? 'bg-mint-50 text-mint-600' : 'text-slate-600 hover:bg-slate-50')}>
                <Icon className="h-4 w-4" />{label}
              </NavLink>
            ))}
            <button onClick={async () => { await api.post('/auth/logout').catch(() => undefined); dispatch(signedOut()); navigate('/') }} className="flex shrink-0 items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-rose-600 hover:bg-rose-50">
              <LogOut className="h-4 w-4" />Sign out
            </button>
          </nav>
        </aside>
        <section className="min-w-0"><Outlet /></section>
      </div>
    </div>
  )
}

export function AccountHeader({ title, text, action }: { title: string; text?: string; action?: React.ReactNode }) {
  return (
    <div className="mb-6 flex flex-wrap items-end justify-between gap-3">
      <div><h1 className="text-2xl font-extrabold tracking-tight">{title}</h1>{text && <p className="mt-1 text-sm text-slate-500">{text}</p>}</div>
      {action}
    </div>
  )
}
