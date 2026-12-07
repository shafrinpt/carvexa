import { ArrowLeft, CalendarClock, CheckCircle2, CircleDot, CreditCard, Download, MapPin, Star, XCircle } from 'lucide-react'
import { useState } from 'react'
import toast from 'react-hot-toast'
import { Link, useParams } from 'react-router-dom'
import { useQueryClient } from '@tanstack/react-query'
import { useBooking, useBookingAction, useRescheduleSlots } from '@/api/queries'
import { DateStrip, SlotGrid } from '@/components/SlotPicker'
import { StatusBadge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { Field, Input, Textarea } from '@/components/ui/Form'
import { ErrorState, Spinner } from '@/components/ui/Feedback'
import { Modal } from '@/components/ui/Modal'
import { Stars } from '@/components/ui/Stars'
import { api, apiError, downloadFile } from '@/lib/api'
import { cn } from '@/lib/cn'
import { dateTime, minutes, money, titleCase } from '@/lib/format'
import { openCheckout } from '@/lib/razorpay'

const track = ['confirmed', 'in_progress', 'completed'] as const

export default function BookingDetail() {
  const { id } = useParams()
  const q = useBooking(id)
  const action = useBookingAction()
  const qc = useQueryClient()
  const [modal, setModal] = useState<'cancel' | 'reschedule' | 'review' | null>(null)
  const [reason, setReason] = useState('')
  const [date, setDate] = useState<string | null>(null)
  const [slot, setSlot] = useState<string | null>(null)
  const [rating, setRating] = useState(5)
  const [review, setReview] = useState({ title: '', comment: '' })
  const [paying, setPaying] = useState(false)
  const slots = useRescheduleSlots(Number(id), modal === 'reschedule' ? date : null)

  if (q.isPending) return <Spinner />
  if (q.isError) return <ErrorState error={q.error} onRetry={() => q.refetch()} />
  const { data: b, meta } = q.data
  const stepIndex = b.status === 'pending' ? -1 : track.indexOf(b.status as (typeof track)[number])

  const run = async (kind: 'cancel' | 'reschedule' | 'review', body: object, msg: string) => {
    try { await action.mutateAsync({ id: b.id, action: kind, body }); toast.success(msg); setModal(null) } catch (e) { toast.error(apiError(e).message) }
  }
  const pay = async () => {
    setPaying(true)
    try {
      const order = (await api.post(`/customer/bookings/${b.id}/pay`)).data.data
      const signed = await openCheckout(order)
      await api.post(`/customer/bookings/${b.id}/pay/verify`, signed)
      toast.success('Payment successful!')
      qc.invalidateQueries({ queryKey: ['booking', id] })
    } catch (e) { toast.error(apiError(e).message) } finally { setPaying(false) }
  }

  return (
    <>
      <Link to="/account/bookings" className="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-navy-900"><ArrowLeft className="h-4 w-4" />All bookings</Link>
      <div className="rounded-3xl bg-navy-900 p-6 text-white sm:p-8">
        <div className="flex flex-wrap items-start justify-between gap-4">
          <div><p className="text-sm text-slate-400">Booking {b.reference}</p><h1 className="mt-1 text-2xl font-extrabold">{dateTime(b.scheduled_start)}</h1>
            <p className="mt-1 text-sm text-slate-300">{b.vehicle?.make} {b.vehicle?.model} · {b.vehicle?.registration_number} · {minutes(b.duration_minutes)}</p></div>
          <div className="flex gap-2"><StatusBadge status={b.status} /><StatusBadge status={b.payment_status} /></div>
        </div>
        {!['cancelled', 'no_show'].includes(b.status) && (
          <div className="mt-8 grid grid-cols-3 gap-2">
            {track.map((s, i) => (
              <div key={s}>
                <div className={cn('h-1.5 rounded-full', i <= stepIndex ? 'bg-mint-400' : 'bg-white/10', i === stepIndex && s === 'in_progress' && 'animate-pulse')} />
                <p className={cn('mt-2 flex items-center gap-1.5 text-xs font-semibold', i <= stepIndex ? 'text-white' : 'text-slate-500')}>{i <= stepIndex ? <CheckCircle2 className="h-3.5 w-3.5 text-mint-400" /> : <CircleDot className="h-3.5 w-3.5" />}{titleCase(s)}</p>
              </div>
            ))}
          </div>
        )}
        {b.status === 'pending' && <p className="mt-6 rounded-xl bg-amber-400/10 p-3 text-sm text-amber-200">Your slot is held. Complete payment to confirm it.</p>}
        {b.bay && b.status === 'in_progress' && <p className="mt-6 flex items-center gap-2 text-sm text-mint-300"><MapPin className="h-4 w-4" />Your car is in {b.bay.name} ({b.bay.code})</p>}
        {b.status === 'cancelled' && <p className="mt-6 flex items-center gap-2 text-sm text-rose-300"><XCircle className="h-4 w-4" />Cancelled{b.cancellation_reason ? ` — ${b.cancellation_reason}` : ''}</p>}
        <div className="mt-6 flex flex-wrap gap-2">
          {meta.can_pay && <Button onClick={pay} loading={paying} icon={<CreditCard className="h-4 w-4" />}>Pay {money(meta.amount_due)}</Button>}
          {meta.can_reschedule && <Button variant="light" onClick={() => { setModal('reschedule'); setDate(null); setSlot(null) }} icon={<CalendarClock className="h-4 w-4" />}>Reschedule</Button>}
          {meta.can_cancel && <Button variant="light" onClick={() => setModal('cancel')} icon={<XCircle className="h-4 w-4" />}>Cancel</Button>}
          {b.invoice && <Button variant="light" onClick={() => downloadFile(`/customer/bookings/${b.id}/invoice`, `${b.invoice!.number}.pdf`).catch((e) => toast.error(apiError(e).message))} icon={<Download className="h-4 w-4" />}>Invoice {b.invoice.number}</Button>}
          {meta.can_review && <Button onClick={() => setModal('review')} icon={<Star className="h-4 w-4" />}>Rate your service</Button>}
        </div>
      </div>

      <div className="mt-6 grid gap-6 lg:grid-cols-2">
        <div className="rounded-2xl bg-white p-6 shadow-soft">
          <h2 className="font-bold">Bill details</h2>
          <ul className="mt-4 space-y-3 text-sm">{b.items?.map((i) => <li key={i.id} className="flex justify-between gap-3"><span>{i.name}<span className="block text-xs text-slate-400">GST {Number(i.tax_rate)}%: {money(i.tax_amount)}</span></span><span className="font-semibold">{money(i.unit_price)}</span></li>)}</ul>
          <dl className="mt-4 space-y-1.5 border-t border-slate-100 pt-4 text-sm">
            <div className="flex justify-between"><dt className="text-slate-500">Subtotal</dt><dd>{money(b.subtotal)}</dd></div>
            {Number(b.discount_amount) > 0 && <div className="flex justify-between text-mint-600"><dt>Discount {b.coupon && `(${b.coupon.code})`}</dt><dd>− {money(b.discount_amount)}</dd></div>}
            <div className="flex justify-between"><dt className="text-slate-500">GST</dt><dd>{money(b.tax_amount)}</dd></div>
            <div className="flex justify-between pt-2 text-base font-extrabold"><dt>Total</dt><dd>{money(b.total_amount)}</dd></div>
            {Number(b.refunded_amount) > 0 && <div className="flex justify-between text-violet-600"><dt>Refunded</dt><dd>{money(b.refunded_amount)}</dd></div>}
          </dl>
          {!!b.payments?.filter((p) => p.status !== 'created').length && (
            <div className="mt-5 border-t border-slate-100 pt-4"><h3 className="text-sm font-semibold">Payments & refunds</h3>
              <ul className="mt-2 space-y-2 text-xs text-slate-600">
                {b.payments.filter((p) => p.status !== 'created').map((p) => <li key={p.id} className="flex justify-between"><span>{titleCase(p.method)} · {dateTime(p.paid_at)}</span><span className="flex items-center gap-2"><StatusBadge status={p.status} />{money(p.amount)}</span></li>)}
                {b.refunds?.map((r) => <li key={r.id} className="flex justify-between"><span>Refund · {r.reason}</span><span className="flex items-center gap-2"><StatusBadge status={r.status} />{money(r.amount)}</span></li>)}
              </ul></div>
          )}
        </div>
        <div className="rounded-2xl bg-white p-6 shadow-soft">
          <h2 className="font-bold">Timeline</h2>
          <ol className="mt-4 space-y-4 border-l-2 border-slate-100 pl-5">
            {b.status_history?.slice().reverse().map((h) => (
              <li key={h.id} className="relative"><span className="absolute -left-[27px] top-1 h-3 w-3 rounded-full bg-mint-400 ring-4 ring-white" />
                <p className="text-sm font-semibold">{titleCase(h.to_status)}</p>{h.note && <p className="text-xs text-slate-500">{h.note}</p>}<p className="text-xs text-slate-400">{dateTime(h.created_at)}</p></li>
            ))}
          </ol>
          {b.review && <div className="mt-6 rounded-xl bg-surface p-4"><Stars value={b.review.rating} /><p className="mt-2 text-sm">{b.review.comment}</p><p className="mt-1 text-xs text-slate-500">Review status: {titleCase(b.review.status ?? '')}</p></div>}
        </div>
      </div>

      <Modal open={modal === 'cancel'} onClose={() => setModal(null)} title="Cancel booking" size="sm"
        footer={<><Button variant="ghost" onClick={() => setModal(null)}>Keep booking</Button><Button variant="danger" loading={action.isPending} disabled={reason.trim().length < 3} onClick={() => run('cancel', { reason }, 'Booking cancelled')}>Cancel booking</Button></>}>
        {meta.refund_if_cancelled_now > 0 ? <p className="rounded-xl bg-mint-50 p-3 text-sm text-mint-600">You’ll receive a refund of <b>{money(meta.refund_if_cancelled_now)}</b> as per our cancellation policy.</p>
          : b.payment_status !== 'unpaid' ? <p className="rounded-xl bg-amber-50 p-3 text-sm text-amber-700">As per our policy, this cancellation is not eligible for a refund.</p> : null}
        <Field label="Reason" className="mt-4"><Textarea value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Tell us why you’re cancelling" maxLength={255} /></Field>
      </Modal>

      <Modal open={modal === 'reschedule'} onClose={() => setModal(null)} title="Reschedule booking" size="lg"
        footer={<><Button variant="ghost" onClick={() => setModal(null)}>Close</Button><Button loading={action.isPending} disabled={!slot} onClick={() => run('reschedule', { scheduled_start: slot }, 'Booking rescheduled')}>Confirm new slot</Button></>}>
        <DateStrip value={date} onChange={(d) => { setDate(d); setSlot(null) }} />
        <div className="mt-4"><SlotGrid query={slots} value={slot} onChange={setSlot} /></div>
      </Modal>

      <Modal open={modal === 'review'} onClose={() => setModal(null)} title="Rate your experience"
        footer={<Button loading={action.isPending} onClick={() => run('review', { rating, ...review }, 'Thanks for your review!')}>Submit review</Button>}>
        <div className="flex justify-center py-2"><Stars value={rating} onChange={setRating} size={32} /></div>
        <Field label="Title" className="mt-4"><Input value={review.title} onChange={(e) => setReview({ ...review, title: e.target.value })} maxLength={150} /></Field>
        <Field label="Your review" className="mt-4"><Textarea value={review.comment} onChange={(e) => setReview({ ...review, comment: e.target.value })} maxLength={2000} /></Field>
      </Modal>
    </>
  )
}
