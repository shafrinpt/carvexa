import { AnimatePresence, motion } from 'framer-motion'
import { Bell, CalendarCheck, ChevronDown, LogOut, Menu, User as UserIcon, X } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link, NavLink, useLocation, useNavigate } from 'react-router-dom'
import { useCategories, useNotifications } from '@/api/queries'
import { api } from '@/lib/api'
import { cn } from '@/lib/cn'
import { signedOut } from '@/store/authSlice'
import { useAppDispatch, useAppSelector } from '@/store'
import { ButtonLink } from '../ui/Button'
import { DynamicIcon } from '../DynamicIcon'
import { Logo } from './Logo'

export function Navbar() {
  const { user } = useAppSelector((s) => s.auth)
  const { pathname } = useLocation()
  const transparent = pathname === '/'
  const [scrolled, setScrolled] = useState(false)
  const [open, setOpen] = useState(false)
  const [svcOpen, setSvcOpen] = useState(false)
  const categories = useCategories()
  const notifications = useNotifications(!!user)
  const dispatch = useAppDispatch()
  const navigate = useNavigate()

  useEffect(() => {
    const on = () => setScrolled(window.scrollY > 12)
    on()
    window.addEventListener('scroll', on, { passive: true })
    return () => window.removeEventListener('scroll', on)
  }, [])
  useEffect(() => { setOpen(false); setSvcOpen(false) }, [pathname])

  const dark = transparent && !scrolled && !open
  const logout = async () => {
    await api.post('/auth/logout').catch(() => undefined)
    dispatch(signedOut())
    navigate('/')
  }
  const link = ({ isActive }: { isActive: boolean }) => cn('rounded-lg px-3 py-2 text-sm font-medium transition', dark ? 'text-white/80 hover:text-white' : 'text-slate-600 hover:text-navy-900', isActive && (dark ? 'text-white' : 'text-navy-900'))

  return (
    <header className={cn('fixed inset-x-0 top-0 z-40 transition-all duration-300', dark ? 'bg-transparent' : 'border-b border-slate-200/70 bg-white/85 shadow-sm backdrop-blur-xl')}>
      <nav className="container-x flex h-18 items-center justify-between gap-4">
        <Link to="/" aria-label="Carvexa home"><Logo light={dark} /></Link>

        <div className="hidden items-center gap-1 lg:flex">
          <div className="relative" onMouseEnter={() => setSvcOpen(true)} onMouseLeave={() => setSvcOpen(false)}>
            <NavLink to="/services" className={(a) => cn(link(a), 'inline-flex items-center gap-1')}>Services <ChevronDown className="h-4 w-4" /></NavLink>
            <AnimatePresence>
              {svcOpen && !!categories.data?.length && (
                <motion.div initial={{ opacity: 0, y: 8 }} animate={{ opacity: 1, y: 0 }} exit={{ opacity: 0, y: 8 }} className="absolute left-0 top-full w-[34rem] pt-3">
                  <div className="grid grid-cols-2 gap-1 rounded-2xl border border-slate-100 bg-white p-3 shadow-2xl">
                    {categories.data.map((c) => (
                      <Link key={c.id} to={`/services/category/${c.slug}`} className="flex gap-3 rounded-xl p-3 transition hover:bg-slate-50">
                        <span className="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-mint-50 text-mint-600"><DynamicIcon name={c.icon} className="h-5 w-5" /></span>
                        <span><span className="block text-sm font-semibold text-navy-900">{c.name}</span><span className="line-clamp-1 text-xs text-slate-500">{c.tagline}</span></span>
                      </Link>
                    ))}
                  </div>
                </motion.div>
              )}
            </AnimatePresence>
          </div>
          <NavLink to="/packages" className={link}>Packages</NavLink>
          <NavLink to="/offers" className={link}>Offers</NavLink>
          <NavLink to="/insurance" className={link}>Insurance</NavLink>
          <NavLink to="/reviews" className={link}>Reviews</NavLink>
          <NavLink to="/contact" className={link}>Contact</NavLink>
        </div>

        <div className="flex items-center gap-2">
          {user ? (
            <>
              <Link to="/account/notifications" className={cn('relative rounded-xl p-2.5 transition', dark ? 'text-white hover:bg-white/10' : 'text-slate-600 hover:bg-slate-100')} aria-label="Notifications">
                <Bell className="h-5 w-5" />
                {!!notifications.data?.unread_count && <span className="absolute right-1.5 top-1.5 grid h-4 min-w-4 place-items-center rounded-full bg-mint-400 px-1 text-[10px] font-bold text-navy-900">{notifications.data.unread_count}</span>}
              </Link>
              <Link to="/account" className={cn('hidden items-center gap-2 rounded-xl px-3 py-2 text-sm font-semibold sm:flex', dark ? 'text-white hover:bg-white/10' : 'text-navy-900 hover:bg-slate-100')}>
                <span className="grid h-7 w-7 place-items-center rounded-full bg-mint-400 text-xs font-bold text-navy-900">{user.name.charAt(0)}</span>
                {user.name.split(' ')[0]}
              </Link>
            </>
          ) : (
            <Link to="/login" className={cn('hidden rounded-xl px-4 py-2 text-sm font-semibold sm:block', dark ? 'text-white hover:bg-white/10' : 'text-navy-900 hover:bg-slate-100')}>Sign in</Link>
          )}
          <ButtonLink to="/book" size="sm" className="hidden sm:inline-flex" icon={<CalendarCheck className="h-4 w-4" />}>Book now</ButtonLink>
          <button className={cn('rounded-xl p-2.5 lg:hidden', dark ? 'text-white' : 'text-navy-900')} onClick={() => setOpen((o) => !o)} aria-label="Menu" aria-expanded={open}>
            {open ? <X className="h-5 w-5" /> : <Menu className="h-5 w-5" />}
          </button>
        </div>
      </nav>

      <AnimatePresence>
        {open && (
          <motion.div initial={{ height: 0 }} animate={{ height: 'auto' }} exit={{ height: 0 }} className="overflow-hidden border-t border-slate-100 bg-white lg:hidden">
            <div className="container-x space-y-1 py-4">
              {[['/services', 'All services'], ...(categories.data ?? []).map((c) => [`/services/category/${c.slug}`, c.name]), ['/packages', 'Packages'], ['/offers', 'Offers'], ['/insurance', 'Insurance'], ['/reviews', 'Reviews'], ['/contact', 'Contact']].map(([to, label]) => (
                <Link key={to} to={to} className="block rounded-xl px-3 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50">{label}</Link>
              ))}
              <div className="grid grid-cols-2 gap-2 pt-3">
                {user ? (
                  <>
                    <ButtonLink to="/account" variant="outline" icon={<UserIcon className="h-4 w-4" />}>My account</ButtonLink>
                    <button onClick={logout} className="inline-flex h-11 items-center justify-center gap-2 rounded-xl border border-slate-200 text-sm font-semibold"><LogOut className="h-4 w-4" />Sign out</button>
                  </>
                ) : <ButtonLink to="/login" variant="outline">Sign in</ButtonLink>}
                <ButtonLink to="/book">Book now</ButtonLink>
              </div>
            </div>
          </motion.div>
        )}
      </AnimatePresence>
    </header>
  )
}
