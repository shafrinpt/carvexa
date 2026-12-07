import { createSlice, type PayloadAction } from '@reduxjs/toolkit'

/** Booking wizard selections, kept in Redux so "Book now" buttons anywhere can pre-fill the wizard. */
export interface BookingDraft { vehicleId: number | null; serviceIds: number[]; packageIds: number[]; date: string | null; slot: string | null; couponCode: string }

const initialState: BookingDraft = { vehicleId: null, serviceIds: [], packageIds: [], date: null, slot: null, couponCode: '' }

const slice = createSlice({
  name: 'bookingDraft',
  initialState,
  reducers: {
    toggleService(s, a: PayloadAction<number>) {
      s.serviceIds = s.serviceIds.includes(a.payload) ? s.serviceIds.filter((i) => i !== a.payload) : [...s.serviceIds, a.payload]
      s.slot = null
    },
    togglePackage(s, a: PayloadAction<number>) {
      s.packageIds = s.packageIds.includes(a.payload) ? s.packageIds.filter((i) => i !== a.payload) : [...s.packageIds, a.payload]
      s.slot = null
    },
    preselect(s, a: PayloadAction<{ serviceId?: number; packageId?: number }>) {
      if (a.payload.serviceId && !s.serviceIds.includes(a.payload.serviceId)) s.serviceIds.push(a.payload.serviceId)
      if (a.payload.packageId && !s.packageIds.includes(a.payload.packageId)) s.packageIds.push(a.payload.packageId)
    },
    setVehicle(s, a: PayloadAction<number | null>) { s.vehicleId = a.payload; s.slot = null },
    setDate(s, a: PayloadAction<string | null>) { s.date = a.payload; s.slot = null },
    setSlot(s, a: PayloadAction<string | null>) { s.slot = a.payload },
    setCoupon(s, a: PayloadAction<string>) { s.couponCode = a.payload },
    reset: () => initialState,
  },
})

export const bookingDraft = slice.actions
export default slice.reducer
