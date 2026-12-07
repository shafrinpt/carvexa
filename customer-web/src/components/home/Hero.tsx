import { motion, useMotionValue, useReducedMotion, useScroll, useSpring, useTransform } from 'framer-motion'
import { ArrowRight, BadgeCheck, CalendarCheck, Sparkles, Star, Timer } from 'lucide-react'
import { useRef, type MouseEvent } from 'react'
import { Link } from 'react-router-dom'
import type { HomeData } from '@/api/queries'
import { DynamicIcon } from '@/components/DynamicIcon'
import { ButtonLink } from '@/components/ui/Button'
import { Skeleton } from '@/components/ui/Feedback'
import { cn } from '@/lib/cn'
import { photos } from '@/lib/imagery'

type HeroCopy = { eyebrow?: string; title?: string; subtitle?: string; primary_cta?: string; secondary_cta?: string }

/**
 * Hotspots are placed in % of the bundled wash-tunnel photo (1199×799). The image layer below always
 * keeps that aspect ratio (it "covers" the hero via container units), so the markers stay pinned to
 * the same parts of the car at every screen size. Hidden when an admin banner image replaces the photo.
 */
const HOTSPOTS = [
  { x: 53, y: 43, label: 'pH-neutral snow foam', detail: 'Lifts grit before any contact', side: 'right' },
  { x: 74, y: 58.5, label: 'Ceramic paint protection', detail: '9H gloss that beads water', side: 'left' },
  { x: 63, y: 74, label: 'Underbody rinse', detail: 'Mud and salt, gone', side: 'right' },
] as const

const fadeUp = (delay = 0) => ({ initial: { opacity: 0, y: 24 }, animate: { opacity: 1, y: 0 }, transition: { duration: 0.6, delay, ease: [0.22, 1, 0.36, 1] as const } })

export function Hero({ data, isPending }: { data?: HomeData; isPending: boolean }) {
  const ref = useRef<HTMLElement>(null)
  const reduce = useReducedMotion()
  const s = data?.settings ?? {}
  const copy = (s['content.home_hero'] as HeroCopy) ?? {}
  const banner = data?.banners[0]
  const bannerImage = banner?.image?.url ?? banner?.image?.thumbnail_url ?? null
  const title = banner?.title ?? copy.title ?? 'Everything your car needs.'
  const words = title.split(' ')

  // Scroll parallax + gentle mouse parallax (disabled for reduced motion).
  const { scrollYProgress } = useScroll({ target: ref, offset: ['start start', 'end start'] })
  const scrollY = useTransform(scrollYProgress, [0, 1], ['0%', '14%'])
  const contentY = useTransform(scrollYProgress, [0, 1], ['0%', '-12%'])
  const contentOpacity = useTransform(scrollYProgress, [0, 0.7], [1, 0])
  const mx = useMotionValue(0)
  const my = useMotionValue(0)
  const px = useSpring(useTransform(mx, (v) => v * -14), { stiffness: 60, damping: 20 })
  const py = useSpring(useTransform(my, (v) => v * -10), { stiffness: 60, damping: 20 })
  const onMove = (e: MouseEvent) => {
    if (reduce) return
    const r = e.currentTarget.getBoundingClientRect()
    mx.set((e.clientX - r.left) / r.width - 0.5)
    my.set((e.clientY - r.top) / r.height - 0.5)
  }

  return (
    <section ref={ref} onMouseMove={onMove} className="relative isolate flex min-h-[44rem] flex-col overflow-hidden bg-navy-900 text-white lg:min-h-[min(100svh,58rem)]">
      {/* ---- Photo layer ---- */}
      <motion.div style={{ y: reduce ? 0 : scrollY }} className="absolute inset-0 -z-10">
        <motion.div style={{ x: px, y: py, containerType: 'size' }} className="absolute -inset-4">
          <div
            className="absolute aspect-[1199/799] animate-kenburns"
            style={{ width: 'max(100cqw, 150.07cqh)', left: '68cqw', top: '50cqh', translate: '-68% -50%' }}
          >
            <img
              src={bannerImage ?? photos.washTunnel}
              alt={banner?.title ?? 'Car in the Carvexa foam wash tunnel'}
              fetchPriority="high"
              decoding="async"
              className="h-full w-full object-cover brightness-[1.18] contrast-[1.08] saturate-[0.9]"
            />
            {!bannerImage && !isPending && HOTSPOTS.map((h, i) => (
              <motion.div
                key={h.label}
                initial={{ opacity: 0, scale: 0.6 }}
                animate={{ opacity: 1, scale: 1 }}
                transition={{ delay: 1 + i * 0.25, duration: 0.4 }}
                className="group absolute hidden xl:block"
                style={{ left: `${h.x}%`, top: `${h.y}%` }}
              >
                <span className="absolute -left-3 -top-3 grid h-6 w-6 place-items-center">
                  <span className="absolute h-full w-full animate-ping rounded-full bg-mint-400/60" />
                  <span className="relative h-3 w-3 rounded-full bg-mint-400 ring-4 ring-mint-400/30" />
                </span>
                <span
                  className={cn(
                    'absolute top-1/2 flex -translate-y-1/2 items-center gap-2 whitespace-nowrap',
                    h.side === 'right' ? 'left-5' : 'right-5 flex-row-reverse',
                  )}
                >
                  <span className="h-px w-8 bg-gradient-to-r from-mint-400 to-mint-400/0" />
                  <span className="rounded-xl border border-white/15 bg-navy-900/80 px-3 py-2 shadow-xl backdrop-blur-md transition group-hover:border-mint-400/60 group-hover:bg-navy-900/80">
                    <span className="block text-xs font-bold">{h.label}</span>
                    <span className="block max-h-0 overflow-hidden text-[11px] text-slate-300 transition-all duration-300 group-hover:max-h-6">{h.detail}</span>
                  </span>
                </span>
              </motion.div>
            ))}
          </div>
        </motion.div>
      </motion.div>

      {/* ---- Scrims: readable copy on the left, car stays bright on the right ---- */}
      <div className="absolute inset-0 -z-10 bg-gradient-to-t from-navy-900 via-navy-900/65 to-navy-900/10 lg:bg-gradient-to-r lg:from-navy-900 lg:via-navy-900/70 lg:via-35% lg:to-transparent xl:via-30%" />
      <div className="absolute inset-x-0 bottom-0 -z-10 h-48 bg-gradient-to-t from-navy-900 to-transparent" />
      <div className="absolute inset-x-0 top-0 -z-10 h-32 bg-gradient-to-b from-navy-900/80 to-transparent" />
      <div className="pointer-events-none absolute -left-40 top-1/3 -z-10 h-[30rem] w-[30rem] rounded-full bg-mint-400/10 blur-3xl" />

      {/* ---- Copy ---- */}
      <motion.div style={{ y: reduce ? 0 : contentY, opacity: reduce ? 1 : contentOpacity }} className="container-x flex flex-1 items-center pb-10 pt-32 sm:pt-36">
        <div className="max-w-xl">
          {isPending ? (
            <div className="space-y-4">
              <Skeleton className="h-7 w-52 bg-white/10" />
              <Skeleton className="h-36 w-full bg-white/10" />
              <Skeleton className="h-6 w-3/4 bg-white/10" />
            </div>
          ) : (
            <>
              {copy.eyebrow && (
                <motion.span {...fadeUp()} className="inline-flex items-center gap-2 rounded-full border border-mint-400/30 bg-mint-400/10 px-4 py-1.5 text-xs font-semibold text-mint-300 backdrop-blur">
                  <span className="relative flex h-2 w-2"><span className="absolute h-full w-full animate-ping rounded-full bg-mint-400" /><span className="relative h-2 w-2 rounded-full bg-mint-400" /></span>
                  {copy.eyebrow}
                </motion.span>
              )}
              <h1 className="mt-6 text-[2.75rem] font-extrabold leading-[1.02] tracking-tight sm:text-6xl lg:text-[4.5rem]">
                {words.map((w, i) => (
                  <span key={i} className="inline-block overflow-hidden pb-1 align-bottom">
                    <motion.span
                      initial={{ y: '110%' }}
                      animate={{ y: 0 }}
                      transition={{ duration: 0.7, delay: 0.1 + i * 0.07, ease: [0.22, 1, 0.36, 1] }}
                      className={cn('inline-block', i >= words.length - 2 && 'text-gradient')}
                    >
                      {w}&nbsp;
                    </motion.span>
                  </span>
                ))}
              </h1>
              <motion.p {...fadeUp(0.45)} className="mt-6 text-lg text-slate-200 sm:text-xl">{banner?.subtitle ?? copy.subtitle}</motion.p>
              <motion.div {...fadeUp(0.55)} className="mt-9 flex flex-wrap gap-3">
                <ButtonLink to={banner?.cta_url ?? '/book'} size="lg" icon={<ArrowRight className="h-5 w-5" />} className="group relative overflow-hidden">
                  <span className="pointer-events-none absolute inset-y-0 left-0 w-1/3 animate-shine bg-gradient-to-r from-transparent via-white/50 to-transparent" />
                  {banner?.cta_label ?? copy.primary_cta ?? 'Book a service'}
                </ButtonLink>
                <ButtonLink to="/packages" size="lg" variant="light">{copy.secondary_cta ?? 'Explore packages'}</ButtonLink>
              </motion.div>
              <motion.div {...fadeUp(0.65)} className="mt-10 flex flex-wrap items-center gap-x-7 gap-y-4 text-sm text-slate-300">
                {!!data?.rating.count && (
                  <div className="flex items-center gap-3">
                    <div className="flex -space-x-2">
                      {data.reviews.slice(0, 4).map((r) => (
                        <span key={r.id} className="grid h-9 w-9 place-items-center rounded-full border-2 border-navy-900 bg-mint-400 text-xs font-bold text-navy-900">{r.user?.name.charAt(0)}</span>
                      ))}
                    </div>
                    <div>
                      <div className="flex items-center gap-1 text-white"><Star className="h-4 w-4 fill-amber-400 text-amber-400" /><b>{data.rating.average}</b>/5</div>
                      <span className="text-xs">{data.rating.count} verified reviews</span>
                    </div>
                  </div>
                )}
                <span className="flex items-center gap-2"><BadgeCheck className="h-5 w-5 text-mint-400" />Trained technicians</span>
                <span className="flex items-center gap-2"><Timer className="h-5 w-5 text-mint-400" />On-time delivery</span>
              </motion.div>
            </>
          )}
        </div>
      </motion.div>

      {/* ---- Booking dock ---- */}
      <motion.div {...fadeUp(0.8)} className="container-x relative pb-8 sm:pb-10">
        <div className="flex flex-col gap-4 rounded-3xl border border-white/10 bg-white/[0.06] p-4 shadow-2xl backdrop-blur-xl sm:p-5 lg:flex-row lg:items-center">
          <div className="flex items-center gap-3 lg:w-56 lg:shrink-0">
            <span className="grid h-11 w-11 shrink-0 place-items-center rounded-2xl bg-mint-400 text-navy-900"><Sparkles className="h-5 w-5" /></span>
            <p className="text-sm font-semibold leading-tight">What does your car<br className="hidden lg:block" /> need today?</p>
          </div>
          <div className="-mx-1 flex flex-1 gap-2 overflow-x-auto px-1 pb-1 [mask-image:linear-gradient(to_right,black_88%,transparent)] [scrollbar-width:none] lg:pb-0 2xl:[mask-image:none]">
            {isPending
              ? Array.from({ length: 4 }, (_, i) => <Skeleton key={i} className="h-11 w-32 shrink-0 rounded-2xl bg-white/10" />)
              : data?.categories.map((c) => (
                  <Link
                    key={c.id}
                    to={`/services/category/${c.slug}`}
                    className="group flex h-11 shrink-0 items-center gap-2 rounded-2xl border border-white/10 bg-white/5 px-4 text-sm font-medium transition hover:border-mint-400 hover:bg-mint-400 hover:text-navy-900"
                  >
                    <DynamicIcon name={c.icon} className="h-4 w-4 text-mint-400 transition group-hover:text-navy-900" />
                    {c.name}
                  </Link>
                ))}
          </div>
          <ButtonLink to="/book" icon={<CalendarCheck className="h-4 w-4" />} className="shrink-0">Check free slots</ButtonLink>
        </div>
      </motion.div>
    </section>
  )
}
