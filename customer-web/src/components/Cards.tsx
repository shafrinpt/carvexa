import { motion } from 'framer-motion'
import { ArrowRight, BadgePercent, Check, Clock, Copy, Quote } from 'lucide-react'
import toast from 'react-hot-toast'
import { Link, useNavigate } from 'react-router-dom'
import { cn } from '@/lib/cn'
import { photoFor } from '@/lib/imagery'
import { date, minutes, money } from '@/lib/format'
import { bookingDraft } from '@/store/bookingDraftSlice'
import { useAppDispatch } from '@/store'
import type { Coupon, Media, Package, Review, Service } from '@/types'
import { DynamicIcon } from './DynamicIcon'
import { Badge } from './ui/Badge'
import { Button } from './ui/Button'
import { Stars } from './ui/Stars'

/** Cloudinary image with an on-brand gradient fallback when no image is set. */
export function MediaImage({ media, alt, icon, className, fallback, eager }: { media?: Media | null; alt: string; icon?: string | null; className?: string; fallback?: string; eager?: boolean }) {
  const src = media?.thumbnail_url ?? media?.url ?? fallback
  if (src) return <img src={src} alt={alt} loading={eager ? 'eager' : 'lazy'} decoding="async" className={cn('h-full w-full object-cover', className)} />
  return (
    <div className={cn('relative grid h-full w-full place-items-center overflow-hidden bg-gradient-to-br from-navy-900 via-navy-800 to-navy-700', className)}>
      <div className="grid-bg absolute inset-0" />
      <div className="absolute -right-6 -top-6 h-28 w-28 rounded-full bg-mint-400/25 blur-2xl" />
      <DynamicIcon name={icon} className="relative h-12 w-12 text-mint-400" strokeWidth={1.5} />
    </div>
  )
}

export const fromPrice = (base: string, prices?: { price: string }[]) => Math.min(Number(base), ...(prices ?? []).map((p) => Number(p.price)))

export function ServiceCard({ service, icon }: { service: Service; icon?: string | null }) {
  const dispatch = useAppDispatch()
  const navigate = useNavigate()
  return (
    <motion.article whileHover={{ y: -4 }} className="group flex flex-col overflow-hidden rounded-2xl border border-slate-100 bg-white shadow-soft transition-shadow hover:shadow-xl">
      <Link to={`/services/${service.slug}`} className="relative block aspect-[16/10] overflow-hidden">
        <MediaImage media={service.image} alt={service.name} icon={icon} fallback={photoFor(service.slug, service.category?.slug)} className="transition duration-700 group-hover:scale-110" />
        <div className="pointer-events-none absolute inset-0 bg-gradient-to-t from-navy-900/50 via-transparent to-transparent" />
        {service.is_featured && <Badge tone="navy" className="absolute left-3 top-3">Popular</Badge>}
      </Link>
      <div className="flex flex-1 flex-col p-5">
        {service.category && <p className="text-xs font-semibold uppercase tracking-wider text-mint-600">{service.category.name}</p>}
        <Link to={`/services/${service.slug}`}><h3 className="mt-1 text-lg font-bold leading-snug group-hover:text-mint-600">{service.name}</h3></Link>
        <p className="mt-1.5 line-clamp-2 text-sm text-slate-500">{service.short_description}</p>
        <div className="mt-auto flex items-end justify-between pt-5">
          <div>
            <p className="text-xs text-slate-500">Starts at</p>
            <p className="text-xl font-extrabold">{money(fromPrice(service.base_price, service.prices))}</p>
            <p className="mt-0.5 flex items-center gap-1 text-xs text-slate-500"><Clock className="h-3 w-3" />{minutes(service.duration_minutes)} · + GST</p>
          </div>
          <Button size="sm" onClick={() => { dispatch(bookingDraft.preselect({ serviceId: service.id })); navigate('/book') }}>Book</Button>
        </div>
      </div>
    </motion.article>
  )
}

export function PackageCard({ pkg, highlight }: { pkg: Package; highlight?: boolean }) {
  const dispatch = useAppDispatch()
  const navigate = useNavigate()
  return (
    <motion.article whileHover={{ y: -4 }} className={cn('relative flex flex-col rounded-3xl p-7 transition-shadow', highlight ? 'bg-navy-900 text-white shadow-2xl' : 'border border-slate-200 bg-white shadow-soft hover:shadow-xl')}>
      {pkg.is_featured && <Badge tone="mint" className="absolute right-5 top-5">Best value</Badge>}
      <h3 className="text-xl font-extrabold">{pkg.name}</h3>
      <p className={cn('mt-2 text-sm', highlight ? 'text-slate-300' : 'text-slate-500')}>{pkg.short_description}</p>
      <p className="mt-6 text-4xl font-extrabold tracking-tight">{money(fromPrice(pkg.base_price, pkg.prices))}<span className={cn('ml-1 text-sm font-medium', highlight ? 'text-slate-400' : 'text-slate-500')}>+ GST</span></p>
      <p className={cn('mt-1 flex items-center gap-1 text-xs', highlight ? 'text-slate-400' : 'text-slate-500')}><Clock className="h-3 w-3" />{minutes(pkg.duration_minutes)}</p>
      <ul className="mt-6 space-y-2.5">
        {pkg.services.map((s) => (
          <li key={s.id} className="flex items-start gap-2.5 text-sm"><Check className="mt-0.5 h-4 w-4 shrink-0 text-mint-400" />{s.name}</li>
        ))}
      </ul>
      <div className="mt-auto grid grid-cols-2 gap-2 pt-8">
        <Link to={`/packages/${pkg.slug}`} className={cn('inline-flex h-11 items-center justify-center rounded-xl text-sm font-semibold', highlight ? 'bg-white/10 hover:bg-white/20' : 'border border-slate-200 hover:border-navy-900')}>Details</Link>
        <Button onClick={() => { dispatch(bookingDraft.preselect({ packageId: pkg.id })); navigate('/book') }}>Book</Button>
      </div>
    </motion.article>
  )
}

export function OfferCard({ offer }: { offer: Coupon }) {
  const value = offer.discount_type === 'percent' ? `${Number(offer.discount_value)}% OFF` : `${money(offer.discount_value)} OFF`
  const copy = () => navigator.clipboard?.writeText(offer.code).then(() => toast.success(`Code ${offer.code} copied`))
  return (
    <div className="relative flex overflow-hidden rounded-2xl border border-slate-100 bg-white shadow-soft">
      <div className="flex w-28 shrink-0 flex-col items-center justify-center bg-gradient-to-br from-mint-400 to-mint-500 p-3 text-center text-navy-900">
        <BadgePercent className="h-6 w-6" />
        <span className="mt-1 text-lg font-extrabold leading-tight">{value}</span>
      </div>
      <div className="flex flex-1 flex-col p-5">
        <h3 className="font-bold">{offer.title}</h3>
        <p className="mt-1 text-sm text-slate-500">{offer.description}</p>
        <div className="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-500">
          {Number(offer.min_order_amount) > 0 && <span>Min. order {money(offer.min_order_amount)}</span>}
          {offer.max_discount && <span>Max {money(offer.max_discount)}</span>}
          {offer.ends_at && <span>Valid till {date(offer.ends_at)}</span>}
        </div>
        <button onClick={copy} className="mt-4 inline-flex w-fit items-center gap-2 rounded-lg border-2 border-dashed border-mint-400 px-3 py-1.5 font-mono text-sm font-bold tracking-widest text-navy-900 hover:bg-mint-50">
          {offer.code}<Copy className="h-3.5 w-3.5" />
        </button>
      </div>
    </div>
  )
}

export function ReviewCard({ review }: { review: Review }) {
  return (
    <figure className="flex h-full flex-col rounded-2xl border border-slate-100 bg-white p-6 shadow-soft">
      <Quote className="h-7 w-7 text-mint-400" />
      <Stars value={review.rating} />
      {review.title && <p className="mt-3 font-bold">{review.title}</p>}
      <blockquote className="mt-2 flex-1 text-sm leading-relaxed text-slate-600">{review.comment}</blockquote>
      {review.admin_reply && <p className="mt-3 rounded-xl bg-slate-50 p-3 text-xs text-slate-600"><span className="font-semibold text-navy-900">Carvexa: </span>{review.admin_reply}</p>}
      <figcaption className="mt-5 flex items-center gap-3 border-t border-slate-100 pt-4">
        <span className="grid h-9 w-9 place-items-center rounded-full bg-navy-900 text-sm font-bold text-mint-400">{review.user?.name.charAt(0)}</span>
        <span><span className="block text-sm font-semibold">{review.user?.name}</span><span className="text-xs text-slate-500">{review.user?.city ?? 'Verified customer'} · {date(review.created_at, 'MMM YYYY')}</span></span>
      </figcaption>
    </figure>
  )
}

export function SectionHeading({ eyebrow, title, text, action, light }: { eyebrow?: string; title: string; text?: string; action?: { to: string; label: string }; light?: boolean }) {
  return (
    <div className="mb-10 flex flex-wrap items-end justify-between gap-4">
      <div className="max-w-2xl">
        {eyebrow && <p className="text-sm font-semibold uppercase tracking-widest text-mint-500">{eyebrow}</p>}
        <h2 className={cn('mt-2 text-3xl font-extrabold tracking-tight sm:text-4xl', light && 'text-white')}>{title}</h2>
        {text && <p className={cn('mt-3 text-base', light ? 'text-slate-300' : 'text-slate-500')}>{text}</p>}
      </div>
      {action && <Link to={action.to} className={cn('inline-flex items-center gap-1.5 text-sm font-semibold', light ? 'text-mint-300' : 'text-navy-900 hover:text-mint-600')}>{action.label}<ArrowRight className="h-4 w-4" /></Link>}
    </div>
  )
}
