import { zodResolver } from '@hookform/resolvers/zod'
import { Bell, CheckCheck, Star } from 'lucide-react'
import { useForm } from 'react-hook-form'
import toast from 'react-hot-toast'
import { Link } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { z } from 'zod'
import { useNotifications } from '@/api/queries'
import { AccountHeader } from '@/components/layout/AccountLayout'
import { StatusBadge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { Checkbox, Field, Input } from '@/components/ui/Form'
import { EmptyState, QueryState, Skeleton } from '@/components/ui/Feedback'
import { Stars } from '@/components/ui/Stars'
import { api } from '@/lib/api'
import { cn } from '@/lib/cn'
import { date, fromNow } from '@/lib/format'
import { handleFormError } from '@/lib/forms'
import { userLoaded } from '@/store/authSlice'
import { useAppDispatch, useAppSelector } from '@/store'
import type { Review } from '@/types'

export function NotificationsPage() {
  const q = useNotifications(true)
  const qc = useQueryClient()
  const readAll = async () => { await api.post('/notifications/read-all'); qc.invalidateQueries({ queryKey: ['notifications'] }) }
  const open = async (id: string) => { await api.post(`/notifications/${id}/read`).catch(() => undefined); qc.invalidateQueries({ queryKey: ['notifications'] }) }
  return (
    <>
      <AccountHeader title="Notifications" action={!!q.data?.unread_count && <Button variant="outline" size="sm" icon={<CheckCheck className="h-4 w-4" />} onClick={readAll}>Mark all read</Button>} />
      <QueryState query={q} skeleton={<div className="space-y-2">{[0, 1, 2].map((i) => <Skeleton key={i} className="h-20" />)}</div>}
        empty={(d) => d.data.length ? null : <EmptyState icon={<Bell className="h-6 w-6" />} title="You’re all caught up" />}>
        {(d) => (
          <div className="divide-y divide-slate-100 overflow-hidden rounded-2xl bg-white shadow-soft">
            {d.data.map((n) => {
              const inner = (
                <div className={cn('flex gap-4 p-5 transition hover:bg-slate-50', !n.read_at && 'bg-mint-50/50')}>
                  <span className={cn('mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full', n.read_at ? 'bg-slate-200' : 'bg-mint-400')} />
                  <div className="min-w-0 flex-1"><p className="font-semibold">{n.title}</p><p className="text-sm text-slate-600">{n.message}</p><p className="mt-1 text-xs text-slate-400">{fromNow(n.created_at)}</p></div>
                </div>
              )
              const path = n.action_url ? new URL(n.action_url, window.location.origin).pathname : null
              return path ? <Link key={n.id} to={path} onClick={() => open(n.id)}>{inner}</Link> : <button key={n.id} className="block w-full text-left" onClick={() => open(n.id)}>{inner}</button>
            })}
          </div>
        )}
      </QueryState>
    </>
  )
}

export function MyReviewsPage() {
  const q = useQuery({ queryKey: ['my-reviews'], queryFn: () => api.get<{ data: (Review & { booking: { id: number; reference: string; scheduled_start: string } })[] }>('/customer/reviews').then((r) => r.data.data) })
  return (
    <>
      <AccountHeader title="My reviews" text="Rate completed bookings from the booking page." />
      <QueryState query={q} empty={(d) => d.length ? null : <EmptyState icon={<Star className="h-6 w-6" />} title="No reviews yet" text="After your service is completed you can rate it from My bookings." />}>
        {(d) => <div className="grid gap-4 md:grid-cols-2">{d.map((r) => (
          <div key={r.id} className="rounded-2xl bg-white p-5 shadow-soft">
            <div className="flex items-center justify-between"><Stars value={r.rating} /><StatusBadge status={r.status ?? 'pending'} /></div>
            {r.title && <p className="mt-2 font-bold">{r.title}</p>}<p className="mt-1 text-sm text-slate-600">{r.comment}</p>
            {r.admin_reply && <p className="mt-3 rounded-xl bg-surface p-3 text-xs"><b>Carvexa: </b>{r.admin_reply}</p>}
            <Link to={`/account/bookings/${r.booking.id}`} className="mt-3 block text-xs text-slate-400 hover:text-mint-600">{r.booking.reference} · {date(r.booking.scheduled_start)}</Link>
          </div>
        ))}</div>}
      </QueryState>
    </>
  )
}

const profileSchema = z.object({
  name: z.string().min(2).max(120), phone: z.string().regex(/^\+?[0-9]{10,15}$/, 'Enter a valid mobile number'),
  address_line: z.string().max(255).optional(), city: z.string().max(100).optional(), state: z.string().max(100).optional(),
  postal_code: z.string().regex(/^([0-9]{6})?$/, '6-digit PIN').optional(), marketing_opt_in: z.boolean(),
})
const pwdSchema = z.object({ current_password: z.string().min(1, 'Required'), password: z.string().min(8, 'At least 8 characters').regex(/[A-Za-z]/, 'Include a letter').regex(/\d/, 'Include a number'), password_confirmation: z.string() })
  .refine((d) => d.password === d.password_confirmation, { path: ['password_confirmation'], message: 'Passwords do not match' })

export function ProfilePage() {
  const user = useAppSelector((s) => s.auth.user)!
  const dispatch = useAppDispatch()
  const p = useForm<z.infer<typeof profileSchema>>({ resolver: zodResolver(profileSchema), defaultValues: { name: user.name, phone: user.phone ?? '', address_line: user.address_line ?? '', city: user.city ?? '', state: user.state ?? '', postal_code: user.postal_code ?? '', marketing_opt_in: !!user.marketing_opt_in } })
  const w = useForm<z.infer<typeof pwdSchema>>({ resolver: zodResolver(pwdSchema) })
  return (
    <>
      <AccountHeader title="Profile & security" />
      <div className="grid gap-6 xl:grid-cols-2">
        <form className="rounded-2xl bg-white p-6 shadow-soft" onSubmit={p.handleSubmit(async (v) => { try { const { data } = await api.put('/customer/profile', { ...v, postal_code: v.postal_code || null }); dispatch(userLoaded(data.data)); toast.success('Profile updated') } catch (e) { handleFormError(e, p.setError) } })}>
          <h2 className="font-bold">Personal details</h2>
          <div className="mt-4 grid gap-4 sm:grid-cols-2">
            <Field label="Full name" error={p.formState.errors.name?.message}><Input {...p.register('name')} /></Field>
            <Field label="Email" hint="Contact support to change email"><Input value={user.email} disabled /></Field>
            <Field label="Mobile" error={p.formState.errors.phone?.message}><Input {...p.register('phone')} /></Field>
            <Field label="PIN code" error={p.formState.errors.postal_code?.message}><Input {...p.register('postal_code')} /></Field>
            <Field label="Address" className="sm:col-span-2"><Input {...p.register('address_line')} /></Field>
            <Field label="City"><Input {...p.register('city')} /></Field>
            <Field label="State"><Input {...p.register('state')} /></Field>
            <div className="sm:col-span-2"><Checkbox label="Send me offers and reminders" {...p.register('marketing_opt_in')} /></div>
          </div>
          <Button type="submit" className="mt-5" loading={p.formState.isSubmitting}>Save profile</Button>
        </form>
        <form className="rounded-2xl bg-white p-6 shadow-soft" onSubmit={w.handleSubmit(async (v) => { try { await api.put('/customer/profile/password', v); toast.success('Password changed'); w.reset() } catch (e) { handleFormError(e, w.setError) } })}>
          <h2 className="font-bold">Change password</h2>
          <div className="mt-4 space-y-4">
            <Field label="Current password" error={w.formState.errors.current_password?.message}><Input type="password" autoComplete="current-password" {...w.register('current_password')} /></Field>
            <Field label="New password" error={w.formState.errors.password?.message}><Input type="password" autoComplete="new-password" {...w.register('password')} /></Field>
            <Field label="Confirm new password" error={w.formState.errors.password_confirmation?.message}><Input type="password" autoComplete="new-password" {...w.register('password_confirmation')} /></Field>
          </div>
          <Button type="submit" className="mt-5" loading={w.formState.isSubmitting}>Update password</Button>
        </form>
      </div>
    </>
  )
}
