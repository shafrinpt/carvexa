import { motion } from 'framer-motion'
import { ArrowRight, CalendarCheck, CarFront, CheckCircle2, ShieldCheck, Sparkles, Star } from 'lucide-react'
import { Link } from 'react-router-dom'
import { useHome } from '@/api/queries'
import { MediaImage, OfferCard, PackageCard, ReviewCard, SectionHeading, ServiceCard } from '@/components/Cards'
import { DynamicIcon } from '@/components/DynamicIcon'
import { ButtonLink } from '@/components/ui/Button'
import { CardSkeleton, ErrorState, Skeleton } from '@/components/ui/Feedback'

type Hero = { eyebrow?: string; title?: string; subtitle?: string; primary_cta?: string; secondary_cta?: string }
type Stat = { label: string; value: string }
type Why = { icon: string; title: string; text: string }

const fade = { initial: { opacity: 0, y: 24 }, whileInView: { opacity: 1, y: 0 }, viewport: { once: true, margin: '-80px' }, transition: { duration: 0.5 } }

export default function Home() {
  const { data, isPending, isError, error, refetch } = useHome()
  const s = data?.settings ?? {}
  const hero = (s['content.home_hero'] as Hero) ?? {}
  const banner = data?.banners[0]
  const stats = (s['content.stats'] as Stat[]) ?? []
  const why = (s['content.why_us'] as Why[]) ?? []

  return (
    <>
      {/* ---------- Hero ---------- */}
      <section className="relative overflow-hidden bg-navy-900 pb-20 pt-32 text-white sm:pb-28 sm:pt-40">
        <div className="grid-bg absolute inset-0" />
        <div className="pointer-events-none absolute -left-32 top-20 h-[28rem] w-[28rem] rounded-full bg-mint-400/15 blur-3xl" />
        <div className="pointer-events-none absolute -right-20 bottom-0 h-80 w-80 rounded-full bg-sky-500/10 blur-3xl" />
        <div className="container-x relative grid items-center gap-14 lg:grid-cols-[1.1fr_0.9fr]">
          <div>
            {isPending ? (
              <div className="space-y-4"><Skeleton className="h-6 w-48 bg-white/10" /><Skeleton className="h-16 w-full bg-white/10" /><Skeleton className="h-6 w-3/4 bg-white/10" /></div>
            ) : (
              <motion.div initial={{ opacity: 0, y: 30 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: 0.6 }}>
                {hero.eyebrow && <span className="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/5 px-4 py-1.5 text-xs font-semibold text-mint-300 backdrop-blur"><Sparkles className="h-3.5 w-3.5" />{hero.eyebrow}</span>}
                <h1 className="mt-6 text-4xl font-extrabold leading-[1.05] tracking-tight sm:text-6xl lg:text-7xl">
                  {(banner?.title ?? hero.title ?? 'Everything your car needs.').split(' ').map((w, i, arr) => (
                    <span key={i} className={i >= arr.length - 2 ? 'text-gradient' : undefined}>{w} </span>
                  ))}
                </h1>
                <p className="mt-6 max-w-xl text-lg text-slate-300">{banner?.subtitle ?? hero.subtitle}</p>
                <div className="mt-9 flex flex-wrap gap-3">
                  <ButtonLink to={banner?.cta_url ?? '/book'} size="lg" icon={<ArrowRight className="h-5 w-5" />}>{banner?.cta_label ?? hero.primary_cta ?? 'Book a service'}</ButtonLink>
                  <ButtonLink to="/packages" size="lg" variant="light">{hero.secondary_cta ?? 'Explore packages'}</ButtonLink>
                </div>
                {!!data?.rating.count && (
                  <div className="mt-10 flex items-center gap-4 text-sm text-slate-300">
                    <div className="flex -space-x-2">{data.reviews.slice(0, 4).map((r) => <span key={r.id} className="grid h-9 w-9 place-items-center rounded-full border-2 border-navy-900 bg-mint-400 text-xs font-bold text-navy-900">{r.user?.name.charAt(0)}</span>)}</div>
                    <div><div className="flex items-center gap-1 text-white"><Star className="h-4 w-4 fill-amber-400 text-amber-400" /><b>{data.rating.average}</b>/5</div><span>from {data.rating.count} verified reviews</span></div>
                  </div>
                )}
              </motion.div>
            )}
          </div>

          <motion.div initial={{ opacity: 0, scale: 0.95 }} animate={{ opacity: 1, scale: 1 }} transition={{ duration: 0.7, delay: 0.15 }} className="relative hidden lg:block">
            <div className="relative aspect-[4/5] overflow-hidden rounded-[2rem] border border-white/10 shadow-2xl">
              <MediaImage media={banner?.image} alt="Carvexa service" icon="CarFront" />
            </div>
            <div className="absolute -left-10 bottom-16 animate-float rounded-2xl border border-white/10 bg-navy-800/90 p-4 shadow-2xl backdrop-blur">
              <div className="flex items-center gap-3"><span className="grid h-10 w-10 place-items-center rounded-xl bg-mint-400 text-navy-900"><CalendarCheck className="h-5 w-5" /></span>
                <div><p className="text-xs text-slate-400">Live bay tracking</p><p className="text-sm font-semibold">Know exactly when it’s ready</p></div></div>
            </div>
            <div className="absolute -right-6 top-12 rounded-2xl border border-white/10 bg-white p-4 text-navy-900 shadow-2xl">
              <div className="flex items-center gap-3"><ShieldCheck className="h-8 w-8 text-mint-500" /><div><p className="text-xs text-slate-500">Insurance</p><p className="text-sm font-bold">Expiry reminders</p></div></div>
            </div>
          </motion.div>
        </div>
      </section>

      {isError && <div className="container-x py-12"><ErrorState error={error} onRetry={() => refetch()} /></div>}

      {/* ---------- Stats ---------- */}
      {!!stats.length && (
        <section className="relative z-10 -mt-10">
          <div className="container-x">
            <div className="grid grid-cols-2 gap-px overflow-hidden rounded-3xl bg-slate-200 shadow-xl md:grid-cols-4">
              {stats.map((st) => (
                <div key={st.label} className="bg-white px-6 py-7 text-center"><p className="text-3xl font-extrabold tracking-tight">{st.value}</p><p className="mt-1 text-sm text-slate-500">{st.label}</p></div>
              ))}
            </div>
          </div>
        </section>
      )}

      {/* ---------- Categories ---------- */}
      <section className="py-20 sm:py-24">
        <div className="container-x">
          <SectionHeading eyebrow="What we do" title="Care for every part of your car" text="From a 30-minute express wash to full ceramic protection and certified periodic servicing." action={{ to: '/services', label: 'All services' }} />
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {isPending ? <CardSkeleton count={3} /> : data?.categories.map((c, i) => (
              <motion.div key={c.id} {...fade} transition={{ duration: 0.45, delay: i * 0.05 }}>
                <Link to={`/services/category/${c.slug}`} className="group relative flex h-full items-start gap-5 overflow-hidden rounded-2xl border border-slate-100 bg-white p-6 shadow-soft transition hover:-translate-y-1 hover:border-mint-400/50 hover:shadow-xl">
                  <span className="grid h-14 w-14 shrink-0 place-items-center rounded-2xl bg-navy-900 text-mint-400 transition group-hover:bg-mint-400 group-hover:text-navy-900"><DynamicIcon name={c.icon} className="h-6 w-6" /></span>
                  <span className="flex-1">
                    <span className="block text-lg font-bold">{c.name}</span>
                    <span className="mt-1 block text-sm text-slate-500">{c.tagline}</span>
                    <span className="mt-3 inline-flex items-center gap-1 text-sm font-semibold text-mint-600">{c.services_count} services <ArrowRight className="h-4 w-4 transition group-hover:translate-x-1" /></span>
                  </span>
                </Link>
              </motion.div>
            ))}
          </div>
        </div>
      </section>

      {/* ---------- Featured services ---------- */}
      {(isPending || !!data?.featured_services.length) && (
        <section className="bg-surface py-20 sm:py-24">
          <div className="container-x">
            <SectionHeading eyebrow="Most booked" title="Popular services" action={{ to: '/services', label: 'Browse catalogue' }} />
            <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
              {isPending ? <CardSkeleton count={4} /> : data?.featured_services.map((s) => <ServiceCard key={s.id} service={s} icon={data.categories.find((c) => c.id === s.service_category_id)?.icon} />)}
            </div>
          </div>
        </section>
      )}

      {/* ---------- How it works ---------- */}
      <section className="py-20 sm:py-24">
        <div className="container-x">
          <SectionHeading eyebrow="How it works" title="Booked in under a minute" />
          <div className="grid gap-6 md:grid-cols-4">
            {[
              [CarFront, 'Add your car', 'Pricing adapts to your vehicle type automatically.'],
              [Sparkles, 'Pick services', 'Choose individual services or save with a package.'],
              [CalendarCheck, 'Choose a slot', 'Real-time availability across all our service bays.'],
              [CheckCircle2, 'Track & pay', 'Pay online or at the station. Track progress live.'],
            ].map(([Icon, title, text], i) => {
              const I = Icon as typeof CarFront
              return (
                <motion.div key={title as string} {...fade} transition={{ duration: 0.45, delay: i * 0.08 }} className="relative rounded-2xl border border-slate-100 p-6">
                  <span className="absolute right-5 top-4 text-5xl font-extrabold text-slate-100">0{i + 1}</span>
                  <I className="relative h-8 w-8 text-mint-500" />
                  <h3 className="relative mt-4 font-bold">{title as string}</h3>
                  <p className="relative mt-1 text-sm text-slate-500">{text as string}</p>
                </motion.div>
              )
            })}
          </div>
        </div>
      </section>

      {/* ---------- Packages ---------- */}
      {!!data?.featured_packages.length && (
        <section className="relative overflow-hidden bg-navy-900 py-20 sm:py-24">
          <div className="grid-bg absolute inset-0" />
          <div className="container-x relative">
            <SectionHeading light eyebrow="Service packages" title="Bundle more, save more" text="Curated combinations of our most popular services at a better price." action={{ to: '/packages', label: 'All packages' }} />
            <div className="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
              {data.featured_packages.map((p, i) => <PackageCard key={p.id} pkg={p} highlight={i === 0} />)}
            </div>
          </div>
        </section>
      )}

      {/* ---------- Why us ---------- */}
      {!!why.length && (
        <section className="py-20 sm:py-24">
          <div className="container-x">
            <SectionHeading eyebrow="Why Carvexa" title="Workshop quality, studio finish" />
            <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
              {why.map((w) => (
                <motion.div key={w.title} {...fade} className="rounded-2xl bg-surface p-6">
                  <span className="grid h-12 w-12 place-items-center rounded-xl bg-white text-mint-600 shadow-soft"><DynamicIcon name={w.icon} className="h-6 w-6" /></span>
                  <h3 className="mt-4 font-bold">{w.title}</h3><p className="mt-1 text-sm text-slate-500">{w.text}</p>
                </motion.div>
              ))}
            </div>
          </div>
        </section>
      )}

      {/* ---------- Offers ---------- */}
      {!!data?.offers.length && (
        <section className="bg-surface py-20">
          <div className="container-x">
            <SectionHeading eyebrow="Offers" title="Deals running right now" action={{ to: '/offers', label: 'All offers' }} />
            <div className="grid gap-5 md:grid-cols-2">{data.offers.map((o) => <OfferCard key={o.id} offer={o} />)}</div>
          </div>
        </section>
      )}

      {/* ---------- Insurance ---------- */}
      <section className="py-20 sm:py-24">
        <div className="container-x">
          <div className="relative grid items-center gap-10 overflow-hidden rounded-[2rem] bg-gradient-to-br from-navy-900 to-navy-700 p-8 text-white sm:p-14 lg:grid-cols-2">
            <div className="absolute -right-20 -top-20 h-72 w-72 rounded-full bg-mint-400/20 blur-3xl" />
            <div className="relative">
              <p className="text-sm font-semibold uppercase tracking-widest text-mint-400">Car insurance</p>
              <h2 className="mt-2 text-3xl font-extrabold sm:text-4xl">Never miss a renewal again</h2>
              <p className="mt-4 text-slate-300">Store your policies securely, get reminders before they expire, compare quotes from licensed partners and get help with claims.</p>
              <div className="mt-8 flex flex-wrap gap-3"><ButtonLink to="/insurance">Get a quote</ButtonLink><ButtonLink to="/account/insurance" variant="light">Manage my policies</ButtonLink></div>
            </div>
            <ul className="relative grid gap-3 sm:grid-cols-2">
              {['Expiry reminders by email', 'Quotes from IRDAI-licensed partners', 'Encrypted document vault', 'End-to-end claim assistance'].map((t) => (
                <li key={t} className="flex items-center gap-3 rounded-2xl bg-white/5 p-4 text-sm ring-1 ring-white/10"><ShieldCheck className="h-5 w-5 shrink-0 text-mint-400" />{t}</li>
              ))}
            </ul>
          </div>
        </div>
      </section>

      {/* ---------- Reviews ---------- */}
      {!!data?.reviews.length && (
        <section className="bg-surface py-20 sm:py-24">
          <div className="container-x">
            <SectionHeading eyebrow="Reviews" title="Loved by car owners" action={{ to: '/reviews', label: 'Read all reviews' }} />
            <div className="grid gap-5 md:grid-cols-2 lg:grid-cols-3">{data.reviews.map((r) => <ReviewCard key={r.id} review={r} />)}</div>
          </div>
        </section>
      )}

      {/* ---------- CTA ---------- */}
      <section className="py-20">
        <div className="container-x">
          <div className="flex flex-col items-center rounded-[2rem] bg-mint-400 px-6 py-14 text-center text-navy-900">
            <h2 className="text-3xl font-extrabold sm:text-4xl">Ready when your car is.</h2>
            <p className="mt-3 max-w-lg text-navy-800">Pick a slot that suits you — we’ll take care of the rest.</p>
            <ButtonLink to="/book" variant="dark" size="lg" className="mt-8" icon={<ArrowRight className="h-5 w-5" />}>Book your service</ButtonLink>
          </div>
        </div>
      </section>
    </>
  )
}
