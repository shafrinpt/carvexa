import { AnimatePresence, motion } from 'framer-motion'
import { ArrowLeft, ArrowRight, Car, Check, CreditCard, Plus, Store, Tag } from 'lucide-react'
import { useEffect, useMemo, useState } from 'react'
import toast from 'react-hot-toast'
import { useNavigate } from 'react-router-dom'
import { useQueryClient } from '@tanstack/react-query'
import { useAvailability, useCategories, usePackages, useQuote, useServices, useSettings, useVehicles } from '@/api/queries'
import { fromPrice } from '@/components/Cards'
import { DynamicIcon } from '@/components/DynamicIcon'
import { DateStrip, SlotGrid } from '@/components/SlotPicker'
import { VehicleForm } from '@/components/VehicleForm'
import { Button } from '@/components/ui/Button'
import { Input, Textarea } from '@/components/ui/Form'
import { EmptyState, ErrorState, Skeleton, Spinner } from '@/components/ui/Feedback'
import { Modal } from '@/components/ui/Modal'
import { api, apiError } from '@/lib/api'
import { cn } from '@/lib/cn'
import { dateTime, minutes, money } from '@/lib/format'
import { openCheckout } from '@/lib/razorpay'
import { bookingDraft } from '@/store/bookingDraftSlice'
import { useAppDispatch, useAppSelector } from '@/store'
import type { Booking } from '@/types'

const steps = ['Vehicle', 'Services', 'Date & time', 'Review & pay'] as const

export default function Book() {
  const draft = useAppSelector((s) => s.draft)
  const dispatch = useAppDispatch()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const [step, setStep] = useState(0)
  const [addVehicle, setAddVehicle] = useState(false)
  const [category, setCategory] = useState<string | undefined>()
  const [couponInput, setCouponInput] = useState(draft.couponCode)
  const [pref, setPref] = useState<'online' | 'at_station'>('online')
  const [notes, setNotes] = useState('')
  const [submitting, setSubmitting] = useState(false)

  const vehicles = useVehicles()
  const categories = useCategories()
  const services = useServices({ category })
  const packages = usePackages()
  const settings = useSettings()
  const vehicle = vehicles.data?.find((v) => v.id === draft.vehicleId)
  const allowAtStation = settings.data?.['booking.allow_pay_at_station'] !== false

  useEffect(() => {
    if (!draft.vehicleId && vehicles.data?.length) dispatch(bookingDraft.setVehicle((vehicles.data.find((v) => v.is_default) ?? vehicles.data[0]).id))
  }, [vehicles.data, draft.vehicleId, dispatch])

  const availability = useAvailability({ date: draft.date, service_ids: draft.serviceIds, package_ids: draft.packageIds, vehicle_type_id: vehicle?.vehicle_type_id })
  const quote = useQuote({ vehicle_id: draft.vehicleId, service_ids: draft.serviceIds, package_ids: draft.packageIds, coupon_code: draft.couponCode || undefined })
  const itemsCount = draft.serviceIds.length + draft.packageIds.length

  const canNext = useMemo(() => [!!draft.vehicleId, itemsCount > 0, !!draft.slot, true][step], [step, draft, itemsCount])

  const confirm = async () => {
    setSubmitting(true)
    let booking: Booking | null = null
    try {
      const res = await api.post('/customer/bookings', {
        vehicle_id: draft.vehicleId, service_ids: draft.serviceIds, package_ids: draft.packageIds, coupon_code: draft.couponCode || null,
        scheduled_start: draft.slot, payment_preference: pref, customer_notes: notes || null,
      })
      booking = res.data.data as Booking
      if (pref === 'online') {
        const order = (await api.post(`/customer/bookings/${booking.id}/pay`)).data.data
        const signed = await openCheckout(order)
        await api.post(`/customer/bookings/${booking.id}/pay/verify`, signed)
        toast.success('Payment successful — your booking is confirmed!')
      } else {
        toast.success('Booking confirmed! Pay at the station.')
      }
    } catch (e) {
      const err = apiError(e)
      if (err.code === 'slot_unavailable') {
        toast.error(err.message)
        dispatch(bookingDraft.setSlot(null))
        qc.invalidateQueries({ queryKey: ['availability'] })
        setStep(2)
        setSubmitting(false)
        return
      }
      toast.error(booking ? `${err.message} You can complete payment from your booking.` : err.message)
    }
    setSubmitting(false)
    if (booking) {
      dispatch(bookingDraft.reset())
      qc.invalidateQueries({ queryKey: ['bookings'] })
      navigate(`/account/bookings/${booking.id}`)
    }
  }

  return (
    <div className="min-h-screen bg-surface pb-32 pt-24">
      <div className="container-x max-w-5xl">
        <h1 className="text-3xl font-extrabold tracking-tight">Book a service</h1>
        <ol className="mt-6 grid grid-cols-4 gap-2">
          {steps.map((s, i) => (
            <li key={s}>
              <button type="button" disabled={i > step} onClick={() => setStep(i)} className="w-full text-left">
                <span className={cn('block h-1.5 rounded-full transition-colors', i <= step ? 'bg-mint-400' : 'bg-slate-200')} />
                <span className={cn('mt-2 hidden text-xs font-semibold sm:block', i === step ? 'text-navy-900' : 'text-slate-400')}>{i + 1}. {s}</span>
              </button>
            </li>
          ))}
        </ol>

        <div className="mt-8 grid gap-6 lg:grid-cols-[1fr_320px]">
          <AnimatePresence mode="wait">
            <motion.div key={step} initial={{ opacity: 0, x: 20 }} animate={{ opacity: 1, x: 0 }} exit={{ opacity: 0, x: -20 }} transition={{ duration: 0.2 }} className="min-w-0 rounded-3xl bg-white p-5 shadow-soft sm:p-7">
              {step === 0 && (
                <>
                  <h2 className="text-lg font-bold">Which car are we servicing?</h2>
                  {vehicles.isPending ? <div className="mt-4 grid gap-3 sm:grid-cols-2"><Skeleton className="h-24" /><Skeleton className="h-24" /></div> : vehicles.isError ? <ErrorState error={vehicles.error} onRetry={() => vehicles.refetch()} /> : (
                    <div className="mt-5 grid gap-3 sm:grid-cols-2">
                      {vehicles.data.map((v) => (
                        <button key={v.id} type="button" onClick={() => dispatch(bookingDraft.setVehicle(v.id))} className={cn('flex items-center gap-4 rounded-2xl border-2 p-4 text-left transition', draft.vehicleId === v.id ? 'border-mint-400 bg-mint-50' : 'border-slate-100 hover:border-slate-300')}>
                          <span className="grid h-12 w-12 place-items-center rounded-xl bg-navy-900 text-mint-400"><Car className="h-6 w-6" /></span>
                          <span className="min-w-0 flex-1"><span className="block font-bold">{v.make} {v.model}</span><span className="block text-sm text-slate-500">{v.registration_number} · {v.vehicle_type?.name}</span></span>
                          {draft.vehicleId === v.id && <Check className="h-5 w-5 text-mint-600" />}
                        </button>
                      ))}
                      <button type="button" onClick={() => setAddVehicle(true)} className="flex items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-slate-200 p-4 text-sm font-semibold text-slate-500 hover:border-mint-400 hover:text-mint-600"><Plus className="h-5 w-5" />Add a vehicle</button>
                    </div>
                  )}
                </>
              )}

              {step === 1 && (
                <>
                  <h2 className="text-lg font-bold">Choose services</h2>
                  <div className="-mx-1 mt-4 flex gap-2 overflow-x-auto px-1 pb-1">
                    {[{ slug: undefined, name: 'All', icon: 'LayoutGrid' }, ...(categories.data ?? [])].map((c) => (
                      <button key={c.name} type="button" onClick={() => setCategory(c.slug)} className={cn('inline-flex shrink-0 items-center gap-1.5 rounded-full px-3.5 py-1.5 text-sm font-semibold', category === c.slug ? 'bg-navy-900 text-white' : 'bg-slate-100 text-slate-600')}>
                        <DynamicIcon name={c.icon} className="h-4 w-4" />{c.name}
                      </button>
                    ))}
                  </div>
                  <div className="mt-4 space-y-2">
                    {services.isPending ? [0, 1, 2].map((i) => <Skeleton key={i} className="h-16" />) : services.data?.map((s) => {
                      const on = draft.serviceIds.includes(s.id)
                      return (
                        <button key={s.id} type="button" onClick={() => dispatch(bookingDraft.toggleService(s.id))} className={cn('flex w-full items-center gap-4 rounded-2xl border-2 p-4 text-left transition', on ? 'border-mint-400 bg-mint-50' : 'border-slate-100 hover:border-slate-300')}>
                          <span className={cn('grid h-6 w-6 shrink-0 place-items-center rounded-md border-2', on ? 'border-mint-500 bg-mint-400 text-navy-900' : 'border-slate-300')}>{on && <Check className="h-4 w-4" />}</span>
                          <span className="min-w-0 flex-1"><span className="block font-semibold">{s.name}</span><span className="block truncate text-xs text-slate-500">{s.short_description}</span></span>
                          <span className="text-right text-sm"><span className="block font-bold">from {money(fromPrice(s.base_price, s.prices))}</span><span className="text-xs text-slate-500">{minutes(s.duration_minutes)}</span></span>
                        </button>
                      )
                    })}
                  </div>
                  {!!packages.data?.length && !category && (
                    <>
                      <h3 className="mt-8 font-bold">Or save with a package</h3>
                      <div className="mt-3 grid gap-2 sm:grid-cols-2">
                        {packages.data.map((p) => {
                          const on = draft.packageIds.includes(p.id)
                          return (
                            <button key={p.id} type="button" onClick={() => dispatch(bookingDraft.togglePackage(p.id))} className={cn('rounded-2xl border-2 p-4 text-left transition', on ? 'border-mint-400 bg-mint-50' : 'border-slate-100 hover:border-slate-300')}>
                              <span className="flex items-center justify-between"><span className="font-bold">{p.name}</span>{on && <Check className="h-5 w-5 text-mint-600" />}</span>
                              <span className="mt-1 block text-xs text-slate-500">{p.services.map((s) => s.name).join(' · ')}</span>
                              <span className="mt-2 block text-sm font-bold">from {money(fromPrice(p.base_price, p.prices))}</span>
                            </button>
                          )
                        })}
                      </div>
                    </>
                  )}
                </>
              )}

              {step === 2 && (
                <>
                  <h2 className="text-lg font-bold">Pick a date & time</h2>
                  <p className="mt-1 text-sm text-slate-500">Estimated duration: <b>{quote.data ? minutes(quote.data.duration_minutes) : '…'}</b>. Slots update live as bays fill up.</p>
                  <div className="mt-5"><DateStrip value={draft.date} onChange={(d) => dispatch(bookingDraft.setDate(d))} days={Number(settings.data?.['booking.max_advance_days'] ?? 14) > 21 ? 21 : 14} /></div>
                  <div className="mt-5"><SlotGrid query={availability} value={draft.slot} onChange={(s) => dispatch(bookingDraft.setSlot(s))} /></div>
                </>
              )}

              {step === 3 && (
                <>
                  <h2 className="text-lg font-bold">Review & confirm</h2>
                  <div className="mt-4 grid gap-3 rounded-2xl bg-surface p-4 text-sm sm:grid-cols-2">
                    <div><p className="text-xs text-slate-500">Vehicle</p><p className="font-semibold">{vehicle?.make} {vehicle?.model} · {vehicle?.registration_number}</p></div>
                    <div><p className="text-xs text-slate-500">Slot</p><p className="font-semibold">{dateTime(draft.slot)}</p></div>
                  </div>
                  <div className="mt-5">
                    <p className="text-sm font-semibold">Coupon</p>
                    <div className="mt-2 flex gap-2">
                      <div className="relative flex-1"><Tag className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" /><Input value={couponInput} onChange={(e) => setCouponInput(e.target.value.toUpperCase())} placeholder="Enter code" className="pl-9 uppercase" /></div>
                      <Button variant="dark" onClick={() => dispatch(bookingDraft.setCoupon(couponInput.trim()))} disabled={!couponInput.trim()}>Apply</Button>
                      {draft.couponCode && <Button variant="ghost" onClick={() => { setCouponInput(''); dispatch(bookingDraft.setCoupon('')) }}>Remove</Button>}
                    </div>
                    {draft.couponCode && quote.data?.coupon_message && <p className={cn('mt-2 text-xs font-medium', quote.data.coupon ? 'text-mint-600' : 'text-rose-600')}>{quote.data.coupon_message}</p>}
                  </div>
                  <div className="mt-6">
                    <p className="text-sm font-semibold">Payment</p>
                    <div className="mt-2 grid gap-2 sm:grid-cols-2">
                      {[{ val: 'online' as const, label: 'Pay online now', hint: 'UPI, cards, netbanking via Razorpay', Icon: CreditCard },
                        ...(allowAtStation ? [{ val: 'at_station' as const, label: 'Pay at station', hint: 'Pay after the service', Icon: Store }] : [])].map(({ val, label, hint, Icon }) => (
                        <button key={val} type="button" onClick={() => setPref(val)} className={cn('flex items-start gap-3 rounded-2xl border-2 p-4 text-left', pref === val ? 'border-mint-400 bg-mint-50' : 'border-slate-100')}>
                          <Icon className="mt-0.5 h-5 w-5 text-navy-900" /><span><span className="block text-sm font-semibold">{label}</span><span className="text-xs text-slate-500">{hint}</span></span>
                        </button>
                      ))}
                    </div>
                  </div>
                  <div className="mt-6"><p className="text-sm font-semibold">Notes for our team (optional)</p><Textarea className="mt-2" maxLength={1000} value={notes} onChange={(e) => setNotes(e.target.value)} placeholder="e.g. Strange noise from front-left wheel" /></div>
                </>
              )}
            </motion.div>
          </AnimatePresence>

          <aside className="lg:sticky lg:top-24 lg:self-start">
            <div className="rounded-3xl bg-navy-900 p-6 text-white shadow-xl">
              <h3 className="font-bold">Summary</h3>
              {itemsCount === 0 ? <p className="mt-3 text-sm text-slate-400">No services selected yet.</p> : quote.isPending ? <div className="mt-4"><Spinner label="Pricing…" /></div> : quote.isError ? <p className="mt-3 text-sm text-rose-300">{apiError(quote.error).message}</p> : quote.data && (
                <div className={cn('transition-opacity', quote.isFetching && 'opacity-60')}>
                  <ul className="mt-4 space-y-2 text-sm">{quote.data.items.map((i) => <li key={i.name} className="flex justify-between gap-3"><span className="text-slate-300">{i.name}</span><span>{money(i.unit_price)}</span></li>)}</ul>
                  <dl className="mt-4 space-y-1.5 border-t border-white/10 pt-4 text-sm">
                    <div className="flex justify-between"><dt className="text-slate-400">Subtotal</dt><dd>{money(quote.data.subtotal)}</dd></div>
                    {quote.data.discount_amount > 0 && <div className="flex justify-between text-mint-300"><dt>Discount ({quote.data.coupon?.code})</dt><dd>− {money(quote.data.discount_amount)}</dd></div>}
                    <div className="flex justify-between"><dt className="text-slate-400">GST</dt><dd>{money(quote.data.tax_amount)}</dd></div>
                    <div className="flex justify-between border-t border-white/10 pt-3 text-lg font-extrabold"><dt>Total</dt><dd>{money(quote.data.total_amount)}</dd></div>
                  </dl>
                </div>
              )}
            </div>
          </aside>
        </div>
      </div>

      <div className="fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white/95 backdrop-blur">
        <div className="container-x flex max-w-5xl items-center justify-between gap-3 py-4">
          <Button variant="ghost" onClick={() => setStep((s) => s - 1)} disabled={step === 0} icon={<ArrowLeft className="h-4 w-4" />}>Back</Button>
          {step < 3 ? <Button onClick={() => setStep((s) => s + 1)} disabled={!canNext}>Continue<ArrowRight className="h-4 w-4" /></Button>
            : <Button size="lg" loading={submitting} disabled={!quote.data || !draft.slot} onClick={confirm}>{pref === 'online' ? `Pay ${quote.data ? money(quote.data.total_amount) : ''}` : 'Confirm booking'}</Button>}
        </div>
      </div>

      <Modal open={addVehicle} onClose={() => setAddVehicle(false)} title="Add a vehicle" size="lg">
        <VehicleForm onSaved={(v) => { dispatch(bookingDraft.setVehicle(v.id)); setAddVehicle(false) }} />
      </Modal>
      {vehicles.data?.length === 0 && step === 0 && !addVehicle && <div className="container-x mt-4 max-w-5xl"><EmptyState title="Add your first vehicle" text="We use the vehicle type to calculate accurate prices." action={<Button onClick={() => setAddVehicle(true)}>Add vehicle</Button>} /></div>}
    </div>
  )
}
