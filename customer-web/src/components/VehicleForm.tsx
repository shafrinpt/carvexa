import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'
import toast from 'react-hot-toast'
import { z } from 'zod'
import { useSaveVehicle, useVehicleTypes } from '@/api/queries'
import { handleFormError } from '@/lib/forms'
import type { Vehicle } from '@/types'
import { Button } from './ui/Button'
import { Checkbox, Field, Input, Select } from './ui/Form'

const schema = z.object({
  vehicle_type_id: z.coerce.number<string>().min(1, 'Choose a vehicle type'),
  make: z.string().min(1, 'Required').max(60),
  model: z.string().min(1, 'Required').max(80),
  year: z.string().optional(),
  registration_number: z.string().transform((v) => v.toUpperCase().replace(/[\s-]/g, '')).pipe(z.string().regex(/^[A-Z]{2}[0-9]{1,2}[A-Z]{0,3}[0-9]{1,4}$|^[0-9]{2}BH[0-9]{4}[A-Z]{1,2}$/, 'e.g. KA01AB1234')),
  fuel_type: z.enum(['petrol', 'diesel', 'cng', 'electric', 'hybrid']),
  color: z.string().max(40).optional(),
  odometer_km: z.string().optional(),
  is_default: z.boolean().optional(),
})
type Form = z.input<typeof schema>

export function VehicleForm({ vehicle, onSaved }: { vehicle?: Vehicle; onSaved: (v: Vehicle) => void }) {
  const types = useVehicleTypes()
  const save = useSaveVehicle()
  const { register, handleSubmit, setError, formState: { errors } } = useForm<Form, unknown, z.output<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: vehicle ? {
      vehicle_type_id: String(vehicle.vehicle_type_id), make: vehicle.make, model: vehicle.model, year: vehicle.year ? String(vehicle.year) : '',
      registration_number: vehicle.registration_number, fuel_type: vehicle.fuel_type as Form['fuel_type'], color: vehicle.color ?? '',
      odometer_km: vehicle.odometer_km ? String(vehicle.odometer_km) : '', is_default: vehicle.is_default,
    } : { fuel_type: 'petrol' },
  })

  const submit = handleSubmit(async (v) => {
    try {
      const saved = await save.mutateAsync({ id: vehicle?.id, ...v, year: v.year ? Number(v.year) : null, odometer_km: v.odometer_km ? Number(v.odometer_km) : null } as Partial<Vehicle> & { id?: number })
      toast.success(vehicle ? 'Vehicle updated' : 'Vehicle added')
      onSaved(saved)
    } catch (e) { handleFormError(e, setError as never) }
  })

  return (
    <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2" noValidate>
      <Field label="Vehicle type" required error={errors.vehicle_type_id?.message} hint="Pricing depends on vehicle type">
        <Select invalid={!!errors.vehicle_type_id} {...register('vehicle_type_id')}>
          <option value="">Select…</option>
          {types.data?.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
        </Select>
      </Field>
      <Field label="Registration number" required error={errors.registration_number?.message}><Input placeholder="KA01AB1234" className="uppercase" invalid={!!errors.registration_number} {...register('registration_number')} /></Field>
      <Field label="Make" required error={errors.make?.message}><Input placeholder="Honda" invalid={!!errors.make} {...register('make')} /></Field>
      <Field label="Model" required error={errors.model?.message}><Input placeholder="City" invalid={!!errors.model} {...register('model')} /></Field>
      <Field label="Fuel" error={errors.fuel_type?.message}>
        <Select {...register('fuel_type')}>{['petrol', 'diesel', 'cng', 'electric', 'hybrid'].map((f) => <option key={f} value={f}>{f.toUpperCase()}</option>)}</Select>
      </Field>
      <Field label="Year" error={errors.year?.message}><Input type="number" inputMode="numeric" placeholder="2022" {...register('year')} /></Field>
      <Field label="Colour"><Input placeholder="White" {...register('color')} /></Field>
      <Field label="Odometer (km)"><Input type="number" inputMode="numeric" {...register('odometer_km')} /></Field>
      <div className="sm:col-span-2"><Checkbox label="Set as my default vehicle" {...register('is_default')} /></div>
      <div className="sm:col-span-2"><Button type="submit" loading={save.isPending} className="w-full sm:w-auto">{vehicle ? 'Save changes' : 'Add vehicle'}</Button></div>
    </form>
  )
}
