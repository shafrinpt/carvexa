import { Clock, Mail, MapPin, Phone } from 'lucide-react'
import { Link } from 'react-router-dom'
import { useCategories, useSettings } from '@/api/queries'
import { Logo } from './Logo'

const days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']
const hhmm = (t: string | null) => (t ? t.slice(0, 5) : '')

export function Footer() {
  const { data: s } = useSettings()
  const { data: categories } = useCategories()
  const str = (k: string) => (s?.[k] as string | undefined) ?? ''

  return (
    <footer className="relative overflow-hidden bg-navy-900 text-slate-300">
      <div className="pointer-events-none absolute -right-40 -top-40 h-96 w-96 rounded-full bg-mint-400/10 blur-3xl" />
      <div className="container-x relative grid gap-10 py-16 md:grid-cols-2 lg:grid-cols-4">
        <div>
          <Logo light tagline />
          <p className="mt-5 max-w-xs text-sm leading-relaxed text-slate-400">Premium washing, detailing, maintenance and insurance assistance — all in one place, booked online in seconds.</p>
        </div>
        <div>
          <h3 className="text-sm font-semibold text-white">Services</h3>
          <ul className="mt-4 space-y-2.5 text-sm">
            {(categories ?? []).map((c) => <li key={c.id}><Link to={`/services/category/${c.slug}`} className="hover:text-mint-300">{c.name}</Link></li>)}
            <li><Link to="/packages" className="hover:text-mint-300">Service packages</Link></li>
          </ul>
        </div>
        <div>
          <h3 className="text-sm font-semibold text-white">Company</h3>
          <ul className="mt-4 space-y-2.5 text-sm">
            <li><Link to="/insurance" className="hover:text-mint-300">Insurance</Link></li>
            <li><Link to="/offers" className="hover:text-mint-300">Offers</Link></li>
            <li><Link to="/reviews" className="hover:text-mint-300">Customer reviews</Link></li>
            <li><Link to="/contact" className="hover:text-mint-300">Contact & FAQ</Link></li>
            <li><Link to="/policies" className="hover:text-mint-300">Terms & policies</Link></li>
          </ul>
        </div>
        <div>
          <h3 className="text-sm font-semibold text-white">Visit us</h3>
          <ul className="mt-4 space-y-3 text-sm">
            {str('business.address') && <li className="flex gap-2.5"><MapPin className="mt-0.5 h-4 w-4 shrink-0 text-mint-400" />{str('business.address')}</li>}
            {str('business.phone') && <li className="flex gap-2.5"><Phone className="h-4 w-4 text-mint-400" /><a href={`tel:${str('business.phone')}`}>{str('business.phone')}</a></li>}
            {str('business.email') && <li className="flex gap-2.5"><Mail className="h-4 w-4 text-mint-400" /><a href={`mailto:${str('business.email')}`}>{str('business.email')}</a></li>}
            {!!s?.business_hours?.length && (
              <li className="flex gap-2.5"><Clock className="mt-0.5 h-4 w-4 shrink-0 text-mint-400" />
                <span className="grid grid-cols-[2.5rem_1fr] gap-x-2 text-xs">
                  {s.business_hours.map((h) => <span key={h.day_of_week} className="contents"><span>{days[h.day_of_week]}</span><span>{h.is_closed ? 'Closed' : `${hhmm(h.opens_at)} – ${hhmm(h.closes_at)}`}</span></span>)}
                </span>
              </li>
            )}
          </ul>
        </div>
      </div>
      <div className="border-t border-white/10">
        <div className="container-x flex flex-col items-center justify-between gap-2 py-6 text-xs text-slate-500 sm:flex-row">
          <p>© {new Date().getFullYear()} {str('business.name') || 'Carvexa'}. All rights reserved.</p>
          <p>Everything your car needs.</p>
        </div>
      </div>
    </footer>
  )
}
