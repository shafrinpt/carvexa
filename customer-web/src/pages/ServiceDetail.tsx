import { CalendarCheck, Check, Clock, Receipt } from 'lucide-react'
import { useNavigate, useParams } from 'react-router-dom'
import { useService, useVehicleTypes } from '@/api/queries'
import { MediaImage, SectionHeading, ServiceCard } from '@/components/Cards'
import { PageHero } from '@/components/layout/SiteLayout'
import { Button } from '@/components/ui/Button'
import { ErrorState, Skeleton } from '@/components/ui/Feedback'
import { minutes, money } from '@/lib/format'
import { bookingDraft } from '@/store/bookingDraftSlice'
import { useAppDispatch } from '@/store'
import { photoFor } from '@/lib/imagery'

export default function ServiceDetail() {
  const { slug } = useParams()
  const q = useService(slug)
  const types = useVehicleTypes()
  const dispatch = useAppDispatch()
  const navigate = useNavigate()
  const s = q.data?.data

  if (q.isError) return <div className="container-x pb-20 pt-32"><ErrorState error={q.error} onRetry={() => q.refetch()} /></div>

  const priceFor = (typeId: number, mult: string) => {
    const row = s?.prices?.find((p) => p.vehicle_type_id === typeId)
    return row ? Number(row.price) : Number(s?.base_price) * Number(mult)
  }
  const durationFor = (typeId: number) => s?.prices?.find((p) => p.vehicle_type_id === typeId)?.duration_minutes ?? s?.duration_minutes ?? 0

  return (
    <>
      <PageHero image={photoFor(s?.slug, s?.category?.slug)} eyebrow={s?.category?.name} title={s?.name ?? 'Loading…'} subtitle={s?.short_description} />
      <section className="py-12">
        <div className="container-x grid gap-10 lg:grid-cols-[1fr_380px]">
          <div>
            <div className="aspect-[16/8] overflow-hidden rounded-3xl">{q.isPending ? <Skeleton className="h-full" /> : <MediaImage media={s?.image} alt={s!.name} icon="Sparkles" fallback={photoFor(s?.slug, s?.category?.slug)} />}</div>
            <div className="prose mt-8 max-w-none">
              <h2 className="text-2xl font-extrabold">About this service</h2>
              <p className="mt-3 whitespace-pre-line text-slate-600">{s?.description}</p>
            </div>
            {!!s?.features?.length && (
              <div className="mt-8 grid gap-3 sm:grid-cols-2">
                {s.features.map((f) => <div key={f} className="flex items-center gap-3 rounded-xl bg-surface p-4 text-sm font-medium"><Check className="h-5 w-5 text-mint-500" />{f}</div>)}
              </div>
            )}
          </div>
          <aside className="lg:sticky lg:top-24 lg:self-start">
            <div className="rounded-3xl border border-slate-100 bg-white p-6 shadow-xl">
              <h3 className="flex items-center gap-2 font-bold"><Receipt className="h-5 w-5 text-mint-500" />Price by vehicle type</h3>
              <ul className="mt-4 divide-y divide-slate-100">
                {types.isPending || q.isPending ? Array.from({ length: 4 }).map((_, i) => <li key={i} className="py-3"><Skeleton className="h-5" /></li>) : types.data?.map((t) => (
                  <li key={t.id} className="flex items-center justify-between py-3 text-sm">
                    <span><span className="font-medium">{t.name}</span><span className="ml-2 inline-flex items-center gap-1 text-xs text-slate-400"><Clock className="h-3 w-3" />{minutes(durationFor(t.id))}</span></span>
                    <span className="font-bold">{money(priceFor(t.id, t.price_multiplier))}</span>
                  </li>
                ))}
              </ul>
              <p className="mt-2 text-xs text-slate-500">GST @ {Number(s?.tax_rate ?? 18)}% extra. Final price is confirmed at checkout.</p>
              <Button className="mt-5 w-full" size="lg" disabled={!s} icon={<CalendarCheck className="h-5 w-5" />} onClick={() => { dispatch(bookingDraft.preselect({ serviceId: s!.id })); navigate('/book') }}>Book this service</Button>
            </div>
          </aside>
        </div>
      </section>
      {!!q.data?.related.length && (
        <section className="bg-surface py-16"><div className="container-x"><SectionHeading title="You might also need" />
          <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">{q.data.related.map((r) => <ServiceCard key={r.id} service={r} />)}</div></div></section>
      )}
    </>
  )
}
