import { FileCheck2, HandHelping, Plus, RefreshCcw, ShieldCheck, ShieldPlus } from 'lucide-react'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import toast from 'react-hot-toast'
import { useQueryClient } from '@tanstack/react-query'
import { useInsurance, useInsuranceMutation, useVehicles } from '@/api/queries'
import { DocumentUpload } from '@/components/FileUpload'
import { AccountHeader } from '@/components/layout/AccountLayout'
import { Badge, StatusBadge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { Checkbox, Field, Input, Select, Textarea } from '@/components/ui/Form'
import { EmptyState, ErrorState, Skeleton } from '@/components/ui/Feedback'
import { Modal } from '@/components/ui/Modal'
import { api, apiError } from '@/lib/api'
import { cn } from '@/lib/cn'
import { date, money, titleCase } from '@/lib/format'
import { handleFormError } from '@/lib/forms'
import type { Policy } from '@/types'

const coverage = ['comprehensive', 'third_party', 'own_damage', 'zero_dep']
const addOns = ['Zero depreciation', 'Engine protection', 'Roadside assistance', 'Return to invoice', 'Consumables cover', 'Key replacement']
const tabs = ['Policies', 'Quotes & enquiries', 'Claims'] as const

export default function InsuranceAccount() {
  const q = useInsurance()
  const vehicles = useVehicles()
  const qc = useQueryClient()
  const [tab, setTab] = useState<(typeof tabs)[number]>('Policies')
  const [modal, setModal] = useState<'enquiry' | 'policy' | { claim: Policy } | { renew: Policy } | null>(null)
  const respond = useInsuranceMutation((b: { id: number; decision: 'accept' | 'reject' }) => api.post(`/customer/insurance/quotations/${b.id}/respond`, { decision: b.decision }))
  const refresh = () => qc.invalidateQueries({ queryKey: ['insurance'] })

  return (
    <>
      <AccountHeader title="Insurance" text="Your policy vault, quotes from licensed partners, renewals and claim help."
        action={<div className="flex gap-2"><Button variant="outline" icon={<Plus className="h-4 w-4" />} onClick={() => setModal('policy')}>Add policy</Button><Button icon={<ShieldPlus className="h-4 w-4" />} onClick={() => setModal('enquiry')}>Get a quote</Button></div>} />
      <div className="mb-4 flex gap-1 overflow-x-auto rounded-xl bg-white p-1 shadow-soft">
        {tabs.map((t) => <button key={t} onClick={() => setTab(t)} className={cn('shrink-0 rounded-lg px-4 py-2 text-sm font-semibold', tab === t ? 'bg-navy-900 text-white' : 'text-slate-600 hover:bg-slate-50')}>{t}</button>)}
      </div>
      {q.isPending ? <div className="space-y-3"><Skeleton className="h-40" /><Skeleton className="h-40" /></div> : q.isError ? <ErrorState error={q.error} onRetry={() => q.refetch()} /> : (
        <>
          {tab === 'Policies' && (q.data.policies.length ? (
            <div className="grid gap-4 md:grid-cols-2">
              {q.data.policies.map((p) => {
                const soon = p.status === 'active' && (p.days_to_expiry ?? 999) <= 30
                const renewing = p.renewal_requests?.find((r) => ['requested', 'in_review', 'quoted'].includes(r.status))
                return (
                  <div key={p.id} className={cn('rounded-2xl bg-white p-5 shadow-soft', soon && 'ring-2 ring-amber-300')}>
                    <div className="flex items-start justify-between gap-3">
                      <div><p className="font-bold">{p.insurer_name}</p><p className="font-mono text-xs text-slate-500">{p.policy_number}</p></div>
                      <div className="flex flex-col items-end gap-1"><StatusBadge status={p.status} />{p.source === 'issued' && <Badge tone="mint">Via Carvexa</Badge>}</div>
                    </div>
                    <dl className="mt-4 grid grid-cols-2 gap-3 text-sm">
                      <div><dt className="text-xs text-slate-500">Vehicle</dt><dd className="font-medium">{p.vehicle?.registration_number}</dd></div>
                      <div><dt className="text-xs text-slate-500">Cover</dt><dd className="font-medium">{titleCase(p.coverage_type)}</dd></div>
                      <div><dt className="text-xs text-slate-500">Valid till</dt><dd className={cn('font-medium', soon && 'text-amber-600')}>{date(p.end_date)}{p.status === 'active' && p.days_to_expiry !== null && ` (${p.days_to_expiry}d)`}</dd></div>
                      <div><dt className="text-xs text-slate-500">Premium</dt><dd className="font-medium">{p.premium_amount ? money(p.premium_amount) : '—'}</dd></div>
                    </dl>
                    <div className="mt-4 border-t border-slate-100 pt-4"><DocumentUpload collection="insurance_policy" ownerType="insurance_policy" ownerId={p.id} documents={p.documents} onUploaded={refresh} /></div>
                    <div className="mt-4 flex flex-wrap gap-2">
                      {renewing ? <Badge tone="violet">Renewal {titleCase(renewing.status)}</Badge> : <Button size="sm" variant={soon ? 'primary' : 'outline'} icon={<RefreshCcw className="h-4 w-4" />} onClick={() => setModal({ renew: p })}>Request renewal</Button>}
                      {p.status === 'active' && <Button size="sm" variant="ghost" icon={<HandHelping className="h-4 w-4" />} onClick={() => setModal({ claim: p })}>Claim help</Button>}
                    </div>
                  </div>
                )
              })}
            </div>
          ) : <EmptyState icon={<ShieldCheck className="h-6 w-6" />} title="No policies saved" text="Add your existing policy to get expiry reminders, or get a quote from our partners." action={<Button onClick={() => setModal('policy')}>Add policy</Button>} />)}

          {tab === 'Quotes & enquiries' && (
            <div className="space-y-6">
              <div>
                <h2 className="mb-3 font-bold">Quotations</h2>
                {q.data.quotations.length ? <div className="space-y-3">{q.data.quotations.map((qt) => (
                  <div key={qt.id} className="rounded-2xl bg-white p-5 shadow-soft">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                      <div><p className="text-xs text-slate-400">{qt.reference} · {qt.partner?.name}</p><p className="font-bold">{qt.plan_name}</p><p className="text-sm text-slate-500">{titleCase(qt.coverage_type)}{qt.idv_amount ? ` · IDV ${money(qt.idv_amount)}` : ''} · valid till {date(qt.valid_until)}</p>
                        {!!qt.add_ons?.length && <p className="mt-1 text-xs text-slate-500">Add-ons: {qt.add_ons.join(', ')}</p>}</div>
                      <div className="text-right"><StatusBadge status={qt.status} /><p className="mt-1 text-xl font-extrabold">{money(qt.total_premium)}</p><p className="text-xs text-slate-500">incl. GST {money(qt.tax_amount)}</p></div>
                    </div>
                    {qt.terms && <p className="mt-3 whitespace-pre-line rounded-xl bg-surface p-3 text-xs text-slate-600">{qt.terms}</p>}
                    {qt.status === 'sent' && <div className="mt-4 flex gap-2"><Button size="sm" loading={respond.isPending} onClick={() => respond.mutateAsync({ id: qt.id, decision: 'accept' }).then(() => toast.success('Quote accepted. The partner will issue your policy.')).catch((e) => toast.error(apiError(e).message))}>Accept quote</Button>
                      <Button size="sm" variant="ghost" onClick={() => respond.mutateAsync({ id: qt.id, decision: 'reject' }).then(() => toast('Quote declined')).catch((e) => toast.error(apiError(e).message))}>Decline</Button></div>}
                  </div>
                ))}</div> : <p className="text-sm text-slate-500">No quotations yet. Authorised partners will send quotes for your enquiries here.</p>}
              </div>
              <div>
                <h2 className="mb-3 font-bold">Enquiries</h2>
                {q.data.enquiries.length ? <div className="space-y-3">{q.data.enquiries.map((e) => (
                  <div key={e.id} className="rounded-2xl bg-white p-5 shadow-soft">
                    <div className="flex items-start justify-between"><div><p className="text-xs text-slate-400">{e.reference} · {date(e.created_at)}</p><p className="font-semibold">{titleCase(e.enquiry_type)} · {titleCase(e.coverage_type)} — {e.vehicle?.registration_number}</p>{e.partner && <p className="text-xs text-slate-500">Assigned to {e.partner.name}</p>}</div><StatusBadge status={e.status} /></div>
                    <div className="mt-3"><DocumentUpload collection="insurance_enquiry" ownerType="insurance_enquiry" ownerId={e.id} documents={e.documents} onUploaded={refresh} /></div>
                  </div>
                ))}</div> : <EmptyState icon={<ShieldPlus className="h-6 w-6" />} title="No enquiries" action={<Button onClick={() => setModal('enquiry')}>Get a quote</Button>} />}
              </div>
            </div>
          )}

          {tab === 'Claims' && (q.data.claims.length ? <div className="space-y-3">{q.data.claims.map((c) => (
            <div key={c.id} className="rounded-2xl bg-white p-5 shadow-soft">
              <div className="flex items-start justify-between gap-3"><div><p className="text-xs text-slate-400">{c.reference} · {c.policy?.insurer_name} {c.policy?.policy_number}</p><p className="font-semibold">{titleCase(c.claim_type)} on {date(c.incident_date)}</p>{c.insurer_claim_number && <p className="text-xs text-slate-500">Insurer claim #: {c.insurer_claim_number}</p>}</div><StatusBadge status={c.status} /></div>
              <p className="mt-2 text-sm text-slate-600">{c.description}</p>
              {c.assistance_notes && <p className="mt-3 rounded-xl bg-mint-50 p-3 text-sm text-mint-600"><b>Carvexa: </b>{c.assistance_notes}</p>}
              <div className="mt-3"><DocumentUpload collection="insurance_claim" ownerType="insurance_claim" ownerId={c.id} documents={c.documents} onUploaded={refresh} /></div>
            </div>
          ))}</div> : <EmptyState icon={<FileCheck2 className="h-6 w-6" />} title="No claims" text="Need help with a claim? Open a policy and tap “Claim help”." />)}
        </>
      )}

      <Modal open={modal === 'enquiry'} onClose={() => setModal(null)} title="Get an insurance quote" size="lg"><EnquiryForm vehicles={vehicles.data ?? []} onDone={() => { setModal(null); setTab('Quotes & enquiries') }} /></Modal>
      <Modal open={modal === 'policy'} onClose={() => setModal(null)} title="Add an existing policy" size="lg"><PolicyForm vehicles={vehicles.data ?? []} onDone={() => setModal(null)} /></Modal>
      <Modal open={!!modal && typeof modal === 'object' && 'renew' in modal} onClose={() => setModal(null)} title="Request renewal">{modal && typeof modal === 'object' && 'renew' in modal && <RenewForm policy={modal.renew} onDone={() => setModal(null)} />}</Modal>
      <Modal open={!!modal && typeof modal === 'object' && 'claim' in modal} onClose={() => setModal(null)} title="Claim assistance" size="lg">{modal && typeof modal === 'object' && 'claim' in modal && <ClaimForm policy={modal.claim} onDone={() => { setModal(null); setTab('Claims') }} />}</Modal>
    </>
  )
}

function EnquiryForm({ vehicles, onDone }: { vehicles: { id: number; registration_number: string; make: string; model: string }[]; onDone: () => void }) {
  const m = useInsuranceMutation((b: object) => api.post('/customer/insurance/enquiries', b))
  const { register, handleSubmit, setError, formState: { errors } } = useForm<{ vehicle_id: string; enquiry_type: string; coverage_type: string; add_ons: string[]; previous_insurer: string; had_claims_last_year: boolean; notes: string }>({ defaultValues: { enquiry_type: 'new', coverage_type: 'comprehensive', add_ons: [] } })
  if (!vehicles.length) return <EmptyState title="Add a vehicle first" text="Quotes are prepared for a specific vehicle." />
  return (
    <form className="grid gap-4 sm:grid-cols-2" onSubmit={handleSubmit(async (v) => { try { await m.mutateAsync({ ...v, vehicle_id: Number(v.vehicle_id) }); toast.success('Enquiry submitted'); onDone() } catch (e) { handleFormError(e, setError as never) } })}>
      <Field label="Vehicle" required error={errors.vehicle_id?.message}><Select {...register('vehicle_id', { required: 'Choose a vehicle' })}><option value="">Select…</option>{vehicles.map((v) => <option key={v.id} value={v.id}>{v.make} {v.model} · {v.registration_number}</option>)}</Select></Field>
      <Field label="Type"><Select {...register('enquiry_type')}><option value="new">New policy</option><option value="renewal">Renewal</option><option value="switch">Switch insurer</option></Select></Field>
      <Field label="Coverage"><Select {...register('coverage_type')}>{coverage.map((c) => <option key={c} value={c}>{titleCase(c)}</option>)}</Select></Field>
      <Field label="Current insurer"><Input {...register('previous_insurer')} /></Field>
      <fieldset className="sm:col-span-2"><legend className="mb-2 text-sm font-medium">Add-ons</legend><div className="grid gap-2 sm:grid-cols-3">{addOns.map((a) => <Checkbox key={a} value={a} label={a} {...register('add_ons')} />)}</div></fieldset>
      <div className="sm:col-span-2"><Checkbox label="I made a claim in the last policy year" {...register('had_claims_last_year')} /></div>
      <Field label="Notes" className="sm:col-span-2"><Textarea {...register('notes')} /></Field>
      <div className="sm:col-span-2"><Button type="submit" loading={m.isPending}>Submit enquiry</Button><p className="mt-2 text-xs text-slate-500">Quotes are issued only by authorised, licensed insurance partners.</p></div>
    </form>
  )
}

function PolicyForm({ vehicles, onDone }: { vehicles: { id: number; registration_number: string; make: string; model: string }[]; onDone: () => void }) {
  const m = useInsuranceMutation((b: object) => api.post('/customer/insurance/policies', b))
  const { register, handleSubmit, setError, formState: { errors } } = useForm<Record<string, string>>({ defaultValues: { coverage_type: 'comprehensive' } })
  if (!vehicles.length) return <EmptyState title="Add a vehicle first" />
  return (
    <form className="grid gap-4 sm:grid-cols-2" onSubmit={handleSubmit(async (v) => { try { await m.mutateAsync({ ...v, vehicle_id: Number(v.vehicle_id), premium_amount: v.premium_amount || null, idv_amount: v.idv_amount || null }); toast.success('Policy saved'); onDone() } catch (e) { handleFormError(e, setError) } })}>
      <Field label="Vehicle" required error={errors.vehicle_id?.message}><Select {...register('vehicle_id', { required: 'Required' })}><option value="">Select…</option>{vehicles.map((v) => <option key={v.id} value={v.id}>{v.make} {v.model} · {v.registration_number}</option>)}</Select></Field>
      <Field label="Insurer" required error={errors.insurer_name?.message}><Input {...register('insurer_name', { required: 'Required' })} /></Field>
      <Field label="Policy number" required error={errors.policy_number?.message}><Input {...register('policy_number', { required: 'Required' })} /></Field>
      <Field label="Coverage"><Select {...register('coverage_type')}>{coverage.map((c) => <option key={c} value={c}>{titleCase(c)}</option>)}</Select></Field>
      <Field label="Start date" required error={errors.start_date?.message}><Input type="date" {...register('start_date', { required: 'Required' })} /></Field>
      <Field label="End date" required error={errors.end_date?.message}><Input type="date" {...register('end_date', { required: 'Required' })} /></Field>
      <Field label="Premium (₹)" error={errors.premium_amount?.message}><Input type="number" step="0.01" {...register('premium_amount')} /></Field>
      <Field label="IDV (₹)" error={errors.idv_amount?.message}><Input type="number" step="0.01" {...register('idv_amount')} /></Field>
      <div className="sm:col-span-2"><Button type="submit" loading={m.isPending}>Save policy</Button><p className="mt-2 text-xs text-slate-500">You can upload the policy PDF after saving.</p></div>
    </form>
  )
}

function RenewForm({ policy, onDone }: { policy: Policy; onDone: () => void }) {
  const [notes, setNotes] = useState('')
  const m = useInsuranceMutation(() => api.post(`/customer/insurance/policies/${policy.id}/renewal`, { notes }))
  return (
    <div className="space-y-4">
      <p className="text-sm text-slate-600">We’ll ask an authorised partner to quote a renewal for <b>{policy.insurer_name} {policy.policy_number}</b> (expires {date(policy.end_date)}).</p>
      <Field label="Anything we should know?"><Textarea value={notes} onChange={(e) => setNotes(e.target.value)} placeholder="e.g. Add zero-dep cover this year" /></Field>
      <Button loading={m.isPending} onClick={() => m.mutateAsync(undefined).then(() => { toast.success('Renewal requested'); onDone() }).catch((e) => toast.error(apiError(e).message))}>Request renewal</Button>
    </div>
  )
}

function ClaimForm({ policy, onDone }: { policy: Policy; onDone: () => void }) {
  const m = useInsuranceMutation((b: object) => api.post(`/customer/insurance/policies/${policy.id}/claims`, b))
  const { register, handleSubmit, setError, formState: { errors } } = useForm<Record<string, string>>({ defaultValues: { claim_type: 'accident' } })
  return (
    <form className="grid gap-4 sm:grid-cols-2" onSubmit={handleSubmit(async (v) => { try { await m.mutateAsync({ ...v, estimated_amount: v.estimated_amount || null }); toast.success('Claim request submitted. Upload photos & documents from the Claims tab.'); onDone() } catch (e) { handleFormError(e, setError) } })}>
      <Field label="Claim type"><Select {...register('claim_type')}>{['accident', 'theft', 'natural_calamity', 'fire', 'glass', 'other'].map((c) => <option key={c} value={c}>{titleCase(c)}</option>)}</Select></Field>
      <Field label="Incident date" required error={errors.incident_date?.message}><Input type="date" max={new Date().toISOString().slice(0, 10)} {...register('incident_date', { required: 'Required' })} /></Field>
      <Field label="Location" className="sm:col-span-2"><Input {...register('incident_location')} /></Field>
      <Field label="What happened?" required className="sm:col-span-2" error={errors.description?.message} hint="At least 20 characters"><Textarea {...register('description', { required: 'Required', minLength: { value: 20, message: 'Please add a few more details' } })} /></Field>
      <Field label="Estimated repair cost (₹)"><Input type="number" {...register('estimated_amount')} /></Field>
      <div className="sm:col-span-2"><Button type="submit" loading={m.isPending}>Submit claim request</Button></div>
    </form>
  )
}
