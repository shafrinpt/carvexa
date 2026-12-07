import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '@/lib/api'
import type {
  AppNotification, Banner, Booking, BookingMeta, Category, Claim, Coupon, DaySlots, Enquiry, Package, Paginated, Policy,
  Quotation, Quote, Review, Service, Settings, Vehicle, VehicleType,
} from '@/types'

const get = async <T,>(url: string, params?: object) => (await api.get<T>(url, { params })).data

// ---------------- Public ----------------
export interface HomeData {
  settings: Settings; banners: Banner[]; promo_banners: Banner[]; categories: Category[]; featured_services: Service[]
  featured_packages: Package[]; offers: Coupon[]; reviews: Review[]; rating: { average: number; count: number }; insurance_partners: { id: number; name: string }[]
}
export const useHome = () => useQuery({ queryKey: ['public', 'home'], queryFn: () => get<{ data: HomeData }>('/public/home').then((r) => r.data), staleTime: 60_000 })
export const useSettings = () => useQuery({ queryKey: ['public', 'settings'], queryFn: () => get<{ data: Settings }>('/public/settings').then((r) => r.data), staleTime: 5 * 60_000 })
export const useVehicleTypes = () => useQuery({ queryKey: ['public', 'vehicle-types'], queryFn: () => get<{ data: VehicleType[] }>('/public/vehicle-types').then((r) => r.data), staleTime: 10 * 60_000 })
export const useCategories = () => useQuery({ queryKey: ['public', 'categories'], queryFn: () => get<{ data: Category[] }>('/public/categories').then((r) => r.data), staleTime: 60_000 })
export const useCategory = (slug?: string) => useQuery({ queryKey: ['public', 'category', slug], enabled: !!slug, queryFn: () => get<{ data: Category }>(`/public/categories/${slug}`).then((r) => r.data) })
export const useServices = (params: { category?: string; search?: string }) =>
  useQuery({ queryKey: ['public', 'services', params], queryFn: () => get<{ data: Service[] }>('/public/services', params).then((r) => r.data), placeholderData: keepPreviousData })
export const useService = (slug?: string) => useQuery({ queryKey: ['public', 'service', slug], enabled: !!slug, queryFn: () => get<{ data: Service; related: Service[] }>(`/public/services/${slug}`) })
export const usePackages = () => useQuery({ queryKey: ['public', 'packages'], queryFn: () => get<{ data: Package[] }>('/public/packages').then((r) => r.data) })
export const usePackage = (slug?: string) => useQuery({ queryKey: ['public', 'package', slug], enabled: !!slug, queryFn: () => get<{ data: Package }>(`/public/packages/${slug}`).then((r) => r.data) })
export const useOffers = () => useQuery({ queryKey: ['public', 'offers'], queryFn: () => get<{ data: Coupon[] }>('/public/offers').then((r) => r.data) })
export const usePublicReviews = (page: number) => useQuery({ queryKey: ['public', 'reviews', page], queryFn: () => get<Paginated<Review>>('/public/reviews', { page }), placeholderData: keepPreviousData })
export const useAvailability = (p: { date: string | null; service_ids: number[]; package_ids: number[]; vehicle_type_id?: number }) =>
  useQuery({
    queryKey: ['availability', p], enabled: !!p.date && p.service_ids.length + p.package_ids.length > 0, refetchInterval: 30_000,
    queryFn: () => get<{ data: DaySlots }>('/public/availability', p).then((r) => r.data),
  })

// ---------------- Vehicles ----------------
export const useVehicles = (enabled = true) => useQuery({ queryKey: ['vehicles'], enabled, queryFn: () => get<{ data: Vehicle[] }>('/customer/vehicles').then((r) => r.data) })
export function useSaveVehicle() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ id, ...body }: Partial<Vehicle> & { id?: number }) =>
      (id ? api.put(`/customer/vehicles/${id}`, body) : api.post('/customer/vehicles', body)).then((r) => r.data.data as Vehicle),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['vehicles'] }),
  })
}
export function useDeleteVehicle() {
  const qc = useQueryClient()
  return useMutation({ mutationFn: (id: number) => api.delete(`/customer/vehicles/${id}`), onSuccess: () => qc.invalidateQueries({ queryKey: ['vehicles'] }) })
}

// ---------------- Bookings ----------------
export const useQuote = (p: { vehicle_id: number | null; service_ids: number[]; package_ids: number[]; coupon_code?: string }) =>
  useQuery({
    queryKey: ['quote', p], enabled: !!p.vehicle_id && p.service_ids.length + p.package_ids.length > 0, placeholderData: keepPreviousData,
    queryFn: () => api.post<{ data: Quote }>('/customer/bookings/quote', p).then((r) => r.data.data),
  })
export const useBookings = (status: string, page: number) =>
  useQuery({ queryKey: ['bookings', status, page], placeholderData: keepPreviousData, queryFn: () => get<Paginated<Booking>>('/customer/bookings', { status, page }) })
export const useBooking = (id?: string) =>
  useQuery({ queryKey: ['booking', id], enabled: !!id, refetchInterval: 20_000, queryFn: () => get<{ data: Booking; meta: BookingMeta }>(`/customer/bookings/${id}`) })
export const useRescheduleSlots = (id: number, date: string | null) =>
  useQuery({ queryKey: ['reschedule-slots', id, date], enabled: !!date, queryFn: () => get<{ data: DaySlots }>(`/customer/bookings/${id}/reschedule-slots`, { date }).then((r) => r.data) })

export function useBookingAction() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ id, action, body }: { id: number; action: 'cancel' | 'reschedule' | 'review'; body: object }) =>
      api.post(`/customer/bookings/${id}/${action}`, body).then((r) => r.data),
    onSuccess: (_d, v) => { qc.invalidateQueries({ queryKey: ['booking', String(v.id)] }); qc.invalidateQueries({ queryKey: ['bookings'] }) },
  })
}

// ---------------- Insurance ----------------
export interface InsuranceOverview { policies: Policy[]; enquiries: Enquiry[]; quotations: Quotation[]; claims: Claim[] }
export const useInsurance = () => useQuery({ queryKey: ['insurance'], queryFn: () => get<{ data: InsuranceOverview }>('/customer/insurance').then((r) => r.data) })
export function useInsuranceMutation<TBody>(fn: (body: TBody) => Promise<unknown>) {
  const qc = useQueryClient()
  return useMutation({ mutationFn: fn, onSuccess: () => qc.invalidateQueries({ queryKey: ['insurance'] }) })
}

// ---------------- Notifications ----------------
export const useNotifications = (enabled: boolean) =>
  useQuery({ queryKey: ['notifications'], enabled, refetchInterval: 60_000, queryFn: () => get<Paginated<AppNotification> & { unread_count: number }>('/notifications') })
