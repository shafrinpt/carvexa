import { motion } from 'framer-motion'
import { ArrowRight, BadgeCheck, CalendarCheck, CarFront, CheckCircle2, Droplets, Leaf, ShieldCheck, Sparkles, Star, Timer } from 'lucide-react'
import { Link } from 'react-router-dom'
import { useHome } from '@/api/queries'
import { MediaImage, OfferCard, PackageCard, ReviewCard, SectionHeading, ServiceCard } from '@/components/Cards'
import { DynamicIcon } from '@/components/DynamicIcon'
import { Hero } from '@/components/home/Hero'
import { ButtonLink } from '@/components/ui/Button'
import { CardSkeleton, ErrorState, Skeleton } from '@/components/ui/Feedback'
import { photoFor, photos } from '@/lib/imagery'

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
  const marquee = [...(data?.categories ?? []).map((c) => c.name), ...(data?.featured_services ?? []).map((f) => f.name)]

  return (
    <>
      <Hero data={data} isPending={isPending} />

      {/* ---------- Marquee ---------- */}
      {marquee.length > 0 && (
        <div className="relative overflow-hidden border-y border-mint-500/30 bg-mint-400 py-3.5 text-navy-900">
          <div className="flex w-max animate-marquee gap-10 whitespace-nowrap text-sm font-bold uppercase tracking-widest">
            {[...marquee, ...marquee].map((t, i) => <span key={i} className="flex items-center gap-10">{t}<Sparkles className="h-4 w-4" /></span>)}
          </div>
        </div>
      )}

      {isError && <div className="container-x py-12"><ErrorState error={error} onRetry={() => refetch()} /></div>}

      {/* ---------- Stats ---------- */}
      {!!stats.length && (
        <section className="relative z-10 pt-12">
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
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-6">
            {isPending ? <CardSkeleton count={3} /> : data?.categories.map((c, i) => (
              <motion.div key={c.id} {...fade} transition={{ duration: 0.45, delay: i * 0.06 }} className={i < 2 ? 'lg:col-span-3' : 'lg:col-span-2'}>
                <Link to={`/services/category/${c.slug}`} className={`group relative flex h-full overflow-hidden rounded-3xl bg-navy-900 text-white shadow-soft transition hover:-translate-y-1 hover:shadow-2xl ${i < 2 ? 'min-h-80' : 'min-h-64'}`}>
                  <MediaImage media={c.image} alt={c.name} icon={c.icon} fallback={photoFor(c.slug, c.name)} className="absolute inset-0 transition duration-700 group-hover:scale-110" />
                  <div className="absolute inset-0 bg-gradient-to-t from-navy-900 via-navy-900/50 to-navy-900/5 transition group-hover:via-navy-900/40" />
                  <div className="relative mt-auto flex w-full items-end justify-between gap-4 p-6">
                    <div>
                      <span className="mb-3 grid h-11 w-11 place-items-center rounded-xl bg-white/10 text-mint-400 ring-1 ring-white/20 backdrop-blur transition group-hover:bg-mint-400 group-hover:text-navy-900"><DynamicIcon name={c.icon} className="h-5 w-5" /></span>
                      <h3 className="text-xl font-bold sm:text-2xl">{c.name}</h3>
                      <p className="mt-1 text-sm text-slate-300">{c.tagline}</p>
                    </div>
                    <span className="flex shrink-0 items-center gap-1 rounded-full bg-white/10 px-3 py-1.5 text-xs font-semibold backdrop-blur transition group-hover:bg-mint-400 group-hover:text-navy-900">{c.services_count} services <ArrowRight className="h-3.5 w-3.5 transition group-hover:translate-x-0.5" /></span>
                  </div>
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

      {/* ---------- Interior showcase ---------- */}
      <section className="relative overflow-hidden py-20 sm:py-28">
        <div className="container-x grid items-center gap-14 lg:grid-cols-2">
          <div className="grid h-[32rem] grid-cols-2 grid-rows-2 gap-4 sm:h-[36rem]">
            <motion.div {...fade} className="row-span-2 overflow-hidden rounded-3xl shadow-xl"><img src={photos.seatSteam} alt="Steam cleaning fabric seats" loading="lazy" className="h-full w-full object-cover transition duration-700 hover:scale-105" /></motion.div>
            <motion.div {...fade} transition={{ duration: 0.5, delay: 0.1 }} className="overflow-hidden rounded-3xl shadow-xl"><img src={photos.interiorSteam} alt="Steam sanitising the centre console" loading="lazy" className="h-full w-full object-cover transition duration-700 hover:scale-105" /></motion.div>
            <motion.div {...fade} transition={{ duration: 0.5, delay: 0.2 }} className="relative overflow-hidden rounded-3xl shadow-xl">
              <img src={photos.cabinSteam} alt="Steam cleaning the dashboard" loading="lazy" className="h-full w-full object-cover transition duration-700 hover:scale-105" />
              <span className="absolute bottom-3 left-3 rounded-full bg-white/90 px-3 py-1 text-xs font-bold text-navy-900 backdrop-blur">99.9% germ-free cabin</span>
            </motion.div>
          </div>
          <motion.div {...fade}>
            <p className="text-sm font-semibold uppercase tracking-widest text-mint-600">Interior detailing</p>
            <h2 className="mt-2 text-3xl font-extrabold tracking-tight sm:text-5xl">A cabin that feels <span className="text-mint-500">brand new</span></h2>
            <p className="mt-5 text-lg text-slate-600">High-temperature steam lifts stains, kills bacteria and removes odours from seats, vents and every hard-to-reach corner — without harsh chemicals.</p>
            <ul className="mt-8 grid gap-4 sm:grid-cols-2">
              {[[Droplets, 'Dry-steam deep clean', 'Seats, carpets & headliner'], [Leaf, 'Chemical-free sanitising', 'Safe for kids and pets'], [Sparkles, 'Dashboard & vents', 'Dust, grime and odours gone'], [ShieldCheck, 'Leather & fabric care', 'Conditioned and protected']].map(([Icon, t, d]) => {
                const I = Icon as typeof Droplets
                return (
                  <li key={t as string} className="flex gap-3 rounded-2xl border border-slate-100 p-4 shadow-soft">
                    <span className="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-mint-400/15 text-mint-600"><I className="h-5 w-5" /></span>
                    <span><b className="block text-sm">{t as string}</b><span className="text-xs text-slate-500">{d as string}</span></span>
                  </li>
                )
              })}
            </ul>
            <div className="mt-9 flex flex-wrap gap-3">
              <ButtonLink to="/services/category/detailing" icon={<ArrowRight className="h-4 w-4" />}>Explore detailing</ButtonLink>
              <ButtonLink to="/book" variant="outline">Book now</ButtonLink>
            </div>
          </motion.div>
        </div>
      </section>

      {/* ---------- How it works ---------- */}
      <section className="bg-surface py-20 sm:py-24">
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
                <motion.div key={title as string} {...fade} transition={{ duration: 0.45, delay: i * 0.08 }} className="relative rounded-2xl bg-white p-6 shadow-soft transition hover:-translate-y-1 hover:shadow-xl">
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
        <section className="relative overflow-hidden bg-navy-900 py-20 sm:py-28">
          <img src={photos.detailingSpray} alt="" aria-hidden loading="lazy" className="absolute inset-0 h-full w-full object-cover opacity-25" />
          <div className="absolute inset-0 bg-gradient-to-b from-navy-900 via-navy-900/85 to-navy-900" />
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
        <section className="py-20 sm:py-28">
          <div className="container-x grid items-center gap-12 lg:grid-cols-[0.9fr_1.1fr]">
            <motion.div {...fade} className="relative">
              <div className="aspect-square overflow-hidden rounded-[2rem] shadow-2xl"><img src={photos.detailingWipe} alt="Technician finishing a polished bonnet" loading="lazy" className="h-full w-full object-cover" /></div>
              <div className="absolute -bottom-6 -right-4 rounded-2xl bg-navy-900 p-5 text-white shadow-2xl sm:-right-8">
                <p className="text-3xl font-extrabold text-mint-400">{stats[0]?.value ?? '100%'}</p>
                <p className="text-sm text-slate-300">{stats[0]?.label ?? 'Satisfaction focus'}</p>
              </div>
            </motion.div>
            <div>
              <SectionHeading eyebrow="Why Carvexa" title="Workshop quality, studio finish" />
              <div className="grid gap-5 sm:grid-cols-2">
                {why.map((w, i) => (
                  <motion.div key={w.title} {...fade} transition={{ duration: 0.45, delay: i * 0.07 }} className="rounded-2xl bg-surface p-6 transition hover:bg-white hover:shadow-xl">
                    <span className="grid h-12 w-12 place-items-center rounded-xl bg-white text-mint-600 shadow-soft"><DynamicIcon name={w.icon} className="h-6 w-6" /></span>
                    <h3 className="mt-4 font-bold">{w.title}</h3><p className="mt-1 text-sm text-slate-500">{w.text}</p>
                  </motion.div>
                ))}
              </div>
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
          <div className="relative overflow-hidden rounded-[2rem] bg-navy-900 px-6 py-20 text-white sm:px-14">
            <img src={photos.blueSplash} alt="" aria-hidden loading="lazy" className="absolute inset-0 h-full w-full animate-kenburns object-cover object-[center_60%]" />
            <div className="absolute inset-0 bg-gradient-to-r from-navy-900 via-navy-900/80 to-navy-900/10" />
            <div className="relative max-w-xl">
              <h2 className="text-3xl font-extrabold sm:text-5xl">Ready when <span className="text-gradient">your car is.</span></h2>
              <p className="mt-4 text-lg text-slate-200">Pick a slot that suits you — we’ll take care of the rest.</p>
              <div className="mt-8 flex flex-wrap gap-3">
                <ButtonLink to="/book" size="lg" className="shadow-glow" icon={<ArrowRight className="h-5 w-5" />}>Book your service</ButtonLink>
                <ButtonLink to="/offers" size="lg" variant="light">See offers</ButtonLink>
              </div>
            </div>
          </div>
        </div>
      </section>
    </>
  )
}
