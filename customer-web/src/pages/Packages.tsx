import { CalendarCheck, Check } from 'lucide-react'
import { useNavigate, useParams } from 'react-router-dom'
import { usePackage, usePackages, useVehicleTypes } from '@/api/queries'
import { MediaImage, PackageCard } from '@/components/Cards'
import { PageHero } from '@/components/layout/SiteLayout'
import { Button } from '@/components/ui/Button'
import { CardSkeleton, EmptyState, ErrorState, Spinner } from '@/components/ui/Feedback'
import { minutes, money } from '@/lib/format'
import { bookingDraft } from '@/store/bookingDraftSlice'
import { useAppDispatch } from '@/store'
import { photoFor, photos } from '@/lib/imagery'

export function PackagesPage() {
  const q = usePackages()
  return (
    <>
      <PageHero image={photos.detailingSpray} eyebrow="Service packages" title="Bundle more, save more" subtitle="Hand-picked combinations of our most popular services." />
      <section className="py-14"><div className="container-x">
        {q.isError ? <ErrorState error={q.error} onRetry={() => q.refetch()} /> : (
          <div className="grid gap-6 md:grid-cols-2 lg:grid-cols-3">
            {q.isPending ? <CardSkeleton count={3} /> : q.data.length ? q.data.map((p, i) => <PackageCard key={p.id} pkg={p} highlight={i === 1} />) : <div className="col-span-full"><EmptyState title="No packages yet" /></div>}
          </div>
        )}
      </div></section>
    </>
  )
}

export function PackageDetailPage() {
  const { slug } = useParams()
  const q = usePackage(slug)
  const types = useVehicleTypes()
  const dispatch = useAppDispatch()
  const navigate = useNavigate()
  if (q.isPending) return <div className="pt-32"><Spinner /></div>
  if (q.isError) return <div className="container-x pb-20 pt-32"><ErrorState error={q.error} onRetry={() => q.refetch()} /></div>
  const p = q.data
  return (
    <>
      <PageHero image={photoFor(p.slug, p.name)} eyebrow="Package" title={p.name} subtitle={p.short_description} />
      <section className="py-12"><div className="container-x grid gap-10 lg:grid-cols-[1fr_380px]">
        <div>
          <div className="aspect-[16/8] overflow-hidden rounded-3xl"><MediaImage media={p.image} alt={p.name} icon="Package" fallback={photoFor(p.slug, p.name)} /></div>
          <p className="mt-8 whitespace-pre-line text-slate-600">{p.description}</p>
          <h2 className="mt-8 text-xl font-extrabold">What’s included</h2>
          <ul className="mt-4 grid gap-3 sm:grid-cols-2">{p.services.map((s) => <li key={s.id} className="flex items-center gap-3 rounded-xl bg-surface p-4 text-sm font-medium"><Check className="h-5 w-5 text-mint-500" />{s.name}</li>)}</ul>
        </div>
        <aside className="lg:sticky lg:top-24 lg:self-start"><div className="rounded-3xl bg-navy-900 p-6 text-white shadow-xl">
          <p className="text-sm text-slate-400">Duration · {minutes(p.duration_minutes)}</p>
          <ul className="mt-4 divide-y divide-white/10">
            {types.data?.map((t) => {
              const row = p.prices?.find((x) => x.vehicle_type_id === t.id)
              return <li key={t.id} className="flex justify-between py-3 text-sm"><span>{t.name}</span><b>{money(row ? row.price : Number(p.base_price) * Number(t.price_multiplier))}</b></li>
            })}
          </ul>
          <p className="mt-2 text-xs text-slate-400">+ GST @ {Number(p.tax_rate)}%</p>
          <Button className="mt-5 w-full" size="lg" icon={<CalendarCheck className="h-5 w-5" />} onClick={() => { dispatch(bookingDraft.preselect({ packageId: p.id })); navigate('/book') }}>Book this package</Button>
        </div></aside>
      </div></section>
    </>
  )
}
