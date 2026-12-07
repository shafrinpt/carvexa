export interface Media { id: number; url: string | null; thumbnail_url: string | null; download_url: string; original_filename: string; visibility: 'public' | 'private'; collection: string; mime_type: string | null; bytes: number; created_at: string }
export interface User { id: number; name: string; email: string; phone: string | null; role: string; address_line?: string | null; city?: string | null; state?: string | null; postal_code?: string | null; marketing_opt_in?: boolean; created_at?: string }
export interface VehicleType { id: number; name: string; slug: string; price_multiplier: string }
export interface Price { id: number; vehicle_type_id: number; price: string; duration_minutes?: number | null; vehicle_type?: VehicleType }
export interface Category { id: number; name: string; slug: string; tagline: string | null; description: string | null; icon: string | null; image: Media | null; services_count?: number; services?: Service[] }
export interface Service { id: number; service_category_id: number; name: string; slug: string; short_description: string | null; description: string | null; features: string[] | null; duration_minutes: number; base_price: string; tax_rate: string; image: Media | null; is_featured: boolean; category?: Pick<Category, 'id' | 'name' | 'slug'>; prices?: Price[] }
export interface Package { id: number; name: string; slug: string; short_description: string | null; description: string | null; base_price: string; tax_rate: string; duration_minutes: number; image: Media | null; is_featured: boolean; services: Pick<Service, 'id' | 'name' | 'slug'>[]; prices?: Price[] }
export interface Coupon { id: number; code: string; title: string; description: string | null; discount_type: 'percent' | 'fixed'; discount_value: string; max_discount: string | null; min_order_amount: string; ends_at: string | null; image?: Media | null }
export interface Banner { id: number; title: string; subtitle: string | null; cta_label: string | null; cta_url: string | null; placement: string; image: Media | null }
export interface Review { id: number; rating: number; title: string | null; comment: string | null; admin_reply: string | null; created_at: string; user?: { id: number; name: string; city: string | null }; status?: string }
export interface Vehicle { id: number; vehicle_type_id: number; make: string; model: string; year: number | null; registration_number: string; fuel_type: string; color: string | null; odometer_km: number | null; is_default: boolean; vehicle_type?: VehicleType; documents?: Media[]; bookings_count?: number }
export type BookingStatus = 'pending' | 'confirmed' | 'in_progress' | 'completed' | 'cancelled' | 'no_show'
export interface BookingItem { id: number; name: string; item_type: 'service' | 'package'; quantity: number; duration_minutes: number; unit_price: string; discount_amount: string; tax_rate: string; tax_amount: string; line_total: string }
export interface Payment { id: number; method: string; amount: string; status: string; paid_at: string | null; gateway_payment_id: string | null; refunded_amount: string }
export interface Refund { id: number; amount: string; status: string; reason: string | null; created_at: string; processed_at: string | null }
export interface Booking {
  id: number; reference: string; status: BookingStatus; payment_status: string; payment_preference: string; source: string
  scheduled_start: string; scheduled_end: string; duration_minutes: number; subtotal: string; discount_amount: string; tax_amount: string
  total_amount: string; refunded_amount: string; customer_notes: string | null; reschedule_count: number; cancellation_reason: string | null
  vehicle?: Vehicle; items?: BookingItem[]; bay?: { id: number; name: string; code: string } | null
  status_history?: { id: number; from_status: string | null; to_status: string; note: string | null; created_at: string }[]
  payments?: Payment[]; refunds?: Refund[]; invoice?: { id: number; number: string; issued_on: string } | null; review?: Review | null
  coupon?: { code: string; title: string } | null
}
export interface BookingMeta { amount_due: number; refund_if_cancelled_now: number; can_cancel: boolean; can_reschedule: boolean; can_review: boolean; can_pay: boolean }
export interface QuoteItem { name: string; item_type: string; unit_price: number; discount_amount: number; tax_rate: number; tax_amount: number; line_total: number; duration_minutes: number }
export interface Quote { items: QuoteItem[]; subtotal: number; discount_amount: number; tax_amount: number; total_amount: number; duration_minutes: number; coupon: { code: string; title: string } | null; coupon_message: string | null }
export interface Slot { start: string; end: string; time: string; available_bays: number; is_available: boolean }
export interface DaySlots { date: string; is_open: boolean; opens_at: string | null; closes_at: string | null; slots: Slot[] }
export interface Paginated<T> { data: T[]; current_page: number; last_page: number; total: number; per_page: number }
export interface Partner { id: number; name: string }
export interface Policy { id: number; vehicle_id: number; insurer_name: string; policy_number: string; coverage_type: string; start_date: string; end_date: string; premium_amount: string | null; idv_amount: string | null; status: string; source: 'external' | 'issued'; days_to_expiry: number | null; vehicle?: Vehicle; partner?: Partner | null; documents?: Media[]; renewal_requests?: { id: number; reference: string; status: string }[] }
export interface Enquiry { id: number; reference: string; enquiry_type: string; coverage_type: string; status: string; created_at: string; vehicle?: Vehicle; partner?: Partner | null; documents?: Media[] }
export interface Quotation { id: number; reference: string; plan_name: string; coverage_type: string; idv_amount: string | null; premium_amount: string; tax_amount: string; total_premium: string; add_ons: string[] | null; terms: string | null; valid_until: string; status: string; partner?: Partner; enquiry?: { id: number; reference: string } | null; policy?: { id: number; policy_number: string } | null }
export interface Claim { id: number; reference: string; claim_type: string; incident_date: string; description: string; status: string; assistance_notes: string | null; insurer_claim_number: string | null; policy?: Pick<Policy, 'id' | 'policy_number' | 'insurer_name'>; documents?: Media[] }
export interface AppNotification { id: string; title: string; message: string; category: string; action_url: string | null; read_at: string | null; created_at: string }
export type Settings = Record<string, unknown> & { business_hours?: { day_of_week: number; opens_at: string | null; closes_at: string | null; is_closed: boolean }[] }
