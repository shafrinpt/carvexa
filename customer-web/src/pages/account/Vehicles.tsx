import { Car, Pencil, Plus, Star, Trash2 } from 'lucide-react'
import { useState } from 'react'
import toast from 'react-hot-toast'
import { useSearchParams } from 'react-router-dom'
import { useQueryClient } from '@tanstack/react-query'
import { useDeleteVehicle, useVehicles } from '@/api/queries'
import { DocumentUpload } from '@/components/FileUpload'
import { AccountHeader } from '@/components/layout/AccountLayout'
import { VehicleForm } from '@/components/VehicleForm'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { EmptyState, QueryState, Skeleton } from '@/components/ui/Feedback'
import { Modal } from '@/components/ui/Modal'
import { apiError } from '@/lib/api'
import { titleCase } from '@/lib/format'
import type { Vehicle } from '@/types'

export default function Vehicles() {
  const [params, setParams] = useSearchParams()
  const q = useVehicles()
  const del = useDeleteVehicle()
  const qc = useQueryClient()
  const [editing, setEditing] = useState<Vehicle | 'new' | null>(params.get('new') ? 'new' : null)
  const [removing, setRemoving] = useState<Vehicle | null>(null)
  const close = () => { setEditing(null); if (params.get('new')) setParams({}) }

  return (
    <>
      <AccountHeader title="My vehicles" text="Pricing is based on each vehicle’s type." action={<Button icon={<Plus className="h-4 w-4" />} onClick={() => setEditing('new')}>Add vehicle</Button>} />
      <QueryState query={q} skeleton={<div className="grid gap-4 md:grid-cols-2"><Skeleton className="h-56" /><Skeleton className="h-56" /></div>}
        empty={(d) => d.length ? null : <EmptyState icon={<Car className="h-6 w-6" />} title="No vehicles yet" text="Add your car to book services and manage insurance." action={<Button onClick={() => setEditing('new')}>Add vehicle</Button>} />}>
        {(list) => (
          <div className="grid gap-4 md:grid-cols-2">
            {list.map((v) => (
              <div key={v.id} className="rounded-2xl bg-white p-5 shadow-soft">
                <div className="flex items-start gap-4">
                  <span className="grid h-12 w-12 place-items-center rounded-xl bg-navy-900 text-mint-400"><Car className="h-6 w-6" /></span>
                  <div className="min-w-0 flex-1">
                    <p className="flex items-center gap-2 font-bold">{v.make} {v.model}{v.is_default && <Badge tone="mint"><Star className="h-3 w-3" />Default</Badge>}</p>
                    <p className="font-mono text-sm tracking-wider text-slate-600">{v.registration_number}</p>
                    <p className="mt-1 text-xs text-slate-500">{v.vehicle_type?.name} · {titleCase(v.fuel_type)}{v.year ? ` · ${v.year}` : ''}{v.color ? ` · ${v.color}` : ''} · {v.bookings_count ?? 0} bookings</p>
                  </div>
                  <div className="flex gap-1">
                    <button onClick={() => setEditing(v)} className="rounded-lg p-2 text-slate-400 hover:bg-slate-100 hover:text-navy-900" aria-label="Edit"><Pencil className="h-4 w-4" /></button>
                    <button onClick={() => setRemoving(v)} className="rounded-lg p-2 text-slate-400 hover:bg-rose-50 hover:text-rose-600" aria-label="Remove"><Trash2 className="h-4 w-4" /></button>
                  </div>
                </div>
                <div className="mt-4 border-t border-slate-100 pt-4">
                  <p className="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-400">Registration certificate (RC)</p>
                  <DocumentUpload collection="vehicle_rc" ownerType="vehicle" ownerId={v.id} documents={v.documents?.filter((d) => d.collection === 'vehicle_rc')} onUploaded={() => qc.invalidateQueries({ queryKey: ['vehicles'] })} />
                </div>
              </div>
            ))}
          </div>
        )}
      </QueryState>
      <Modal open={!!editing} onClose={close} title={editing === 'new' ? 'Add vehicle' : 'Edit vehicle'} size="lg">
        {editing && <VehicleForm vehicle={editing === 'new' ? undefined : editing} onSaved={close} />}
      </Modal>
      <Modal open={!!removing} onClose={() => setRemoving(null)} title="Remove vehicle?" size="sm"
        footer={<><Button variant="ghost" onClick={() => setRemoving(null)}>Keep</Button><Button variant="danger" loading={del.isPending} onClick={() => del.mutateAsync(removing!.id).then(() => { toast.success('Vehicle removed'); setRemoving(null) }).catch((e) => toast.error(apiError(e).message))}>Remove</Button></>}>
        <p className="text-sm text-slate-600">{removing?.make} {removing?.model} ({removing?.registration_number}) will be removed from your account. Past bookings and invoices are kept.</p>
      </Modal>
    </>
  )
}
