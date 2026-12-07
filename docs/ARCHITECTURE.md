# Carvexa — Architecture & Implementation Plan

> **Carvexa — Everything your car needs.**
> Vehicle service station + insurance-assistance platform.

## 1. Requirements analysis

| Area | Key capabilities | Primary actor |
|---|---|---|
| Catalogue | Categories, services, packages, vehicle-type pricing, offers, banners, CMS content | Admin → shown on customer site |
| Booking | Slot discovery, booking, payment, tracking, cancel, reschedule, refund, invoice, history, reviews | Customer / staff (walk-ins) |
| Capacity | Service bays, business hours, closures, **one availability engine for online + walk-in** | System |
| Money | Backend-only pricing, GST, coupons, Razorpay orders + signature/webhook verification, refunds, invoices, expenses | System / admin |
| Insurance | Enquiries, existing-policy vault, private document upload, quotations, renewals, claim assistance, expiry reminders | Customer, admin, **authorised insurance partners only** for quotes & issuance |
| Media | Cloudinary (public images + *authenticated* private documents), metadata in MySQL, streamed downloads | All |
| Ops | Real-time dashboard, calendar, reports (PDF/XLSX/CSV), notifications (mail, database, Pusher), audit log, settings | Admin / manager |

### Roles
| Role | Access |
|---|---|
| `customer` | Customer website & own data only |
| `staff` | Admin portal: bookings, calendar, walk-ins, customers/vehicles (read), reviews |
| `manager` | Everything except roles/users and business settings |
| `admin` | Everything |
| `insurance_partner` | Admin portal, insurance module only, scoped to own partner company. **Only this role can create quotations and issue policies**, and only while the partner is active, verified and its licence is unexpired. |

## 2. System architecture

```
┌──────────────────┐   ┌──────────────────┐
│ customer-web     │   │ admin-web        │   React 19 + Vite + TS + Tailwind v4
│ :5173            │   │ :5174            │   Redux Toolkit (auth/UI), TanStack Query (server state), Axios
└────────┬─────────┘   └────────┬─────────┘
         │ Bearer token (Sanctum)│               Pusher (private channels) ◄──────┐
         ▼                      ▼                                                  │
┌───────────────────────────────────────────────────────────────┐                  │
│ backend (Laravel 13)   /api/v1/...                             │──── broadcast ──┘
│  Controllers (Public / Customer / Admin)  → FormRequests        │
│  Services: AvailabilityService · PricingService · BookingService│
│            PaymentService(Razorpay) · RefundService             │
│            CloudinaryService · InvoiceService · ReportService   │
│            InsuranceService · AuditLogger · SettingsService     │
│  Policies/Gates (role-based) · Audit log · Scheduler · Queue    │
└───────┬───────────────────────────────┬────────────────────────┘
        ▼                               ▼
     MySQL 8+                     Cloudinary (darnrjh4c)
                                  · type=upload        → public images (banners, services)
                                  · type=authenticated → policies, RC, claim docs (never public;
                                                         streamed by backend after authorisation)
```

### Key design decisions
1. **Single availability engine** (`App\Services\AvailabilityService`). Both `POST /customer/bookings` and `POST /admin/bookings/walk-in` call `BookingService::create()` which, inside a DB transaction, locks all active `service_bays` rows (`SELECT … FOR UPDATE`), re-checks overlaps and assigns a free bay. Concurrent requests serialise on the lock, so overbooking is impossible.
2. **Server-side money.** Clients send only IDs (services, packages, vehicle, coupon code). `PricingService` resolves vehicle-type prices, discounts and GST; `RefundService` applies the cancellation policy from settings. Amounts are stored as `decimal(12,2)`.
3. **Payments.** Razorpay order is created server-side for the booking total; the checkout callback is verified with HMAC-SHA256 (`order_id|payment_id`) and the webhook with `X-Razorpay-Signature`. A booking is only marked paid after verification.
4. **Confidential media.** Uploaded with Cloudinary `type=authenticated`; DB stores `public_id` only (no URL). Downloads go through `GET /api/v1/media/{id}/download`, which authorises via policy, obtains a 60-second private download URL server-side and **streams** bytes — the client never sees a Cloudinary URL. Private uploads are refused until `php artisan carvexa:cloudinary-verify` has proven authenticated delivery is blocked publicly.
5. **Versioned REST** under `/api/v1`, consistent envelope `{ data, meta?, message? }`, validation errors as Laravel 422.
6. **Admin → customer sync.** Customer site reads catalogue/banners/content/settings from public endpoints with short TanStack cache; nothing is hard-coded.

## 3. Database ER diagram

```mermaid
erDiagram
    users ||--o{ vehicles : owns
    users }o--o| insurance_partners : "partner staff"
    vehicle_types ||--o{ vehicles : classifies
    service_categories ||--o{ services : contains
    services ||--o{ service_prices : "priced per"
    vehicle_types ||--o{ service_prices : ""
    packages }o--o{ services : "package_service"
    packages ||--o{ package_prices : "priced per"
    vehicle_types ||--o{ package_prices : ""
    service_bays }o--o{ service_categories : "bay capabilities"
    users ||--o{ bookings : places
    vehicles ||--o{ bookings : for
    service_bays ||--o{ bookings : hosts
    coupons ||--o{ bookings : applied
    bookings ||--o{ booking_items : has
    bookings ||--o{ booking_status_histories : tracks
    bookings ||--o{ payments : paid_by
    payments ||--o{ refunds : refunded_by
    bookings ||--o| invoices : billed
    bookings ||--o| reviews : rated
    coupons ||--o{ coupon_redemptions : used
    users ||--o{ insurance_enquiries : raises
    insurance_enquiries ||--o{ insurance_quotations : quoted
    insurance_partners ||--o{ insurance_quotations : issues
    users ||--o{ insurance_policies : holds
    vehicles ||--o{ insurance_policies : covers
    insurance_partners ||--o{ insurance_policies : "issued by"
    insurance_policies ||--o{ insurance_renewal_requests : renews
    insurance_policies ||--o{ insurance_claims : claims
    insurance_policies ||--o{ insurance_reminders : reminded
    media }o--|| users : uploaded_by
    media }o--o| "any model" : "mediable (morph)"
    users ||--o{ audit_logs : performs
    users ||--o{ expenses : records
```

Full column list lives in `backend/database/migrations`. Highlights:

| Table | Notable columns |
|---|---|
| `users` | role, phone, is_active, insurance_partner_id, address fields |
| `vehicle_types` | name, slug, price_multiplier (fallback when no explicit price) |
| `services` | category_id, duration_minutes, base_price, tax_rate, features(json) |
| `service_prices` / `package_prices` | (item_id, vehicle_type_id) unique, price |
| `service_bays` | code, is_active; pivot `bay_service_category` |
| `business_hours` | day_of_week, opens_at, closes_at, is_closed |
| `availability_blocks` | starts_at, ends_at, service_bay_id NULL = whole station |
| `bookings` | reference, source(online/walk_in), status, scheduled_start/end, bay, money columns, payment_status |
| `payments` | method, gateway ids, amount, status, verified_at |
| `refunds` | amount, status, gateway_refund_id |
| `media` | public_id, resource_type, delivery_type(upload/authenticated), visibility, mediable morph, collection |
| `insurance_partners` | licence_number, licence_valid_until, is_verified, is_active |
| `insurance_policies` | source(external/issued), policy_number, end_date, status |
| `audit_logs` | user_id, action, auditable morph, old/new values, ip |

## 4. API surface (v1)

| Prefix | Auth | Purpose |
|---|---|---|
| `/auth/*` | public / sanctum | register, login, logout, me, forgot/reset password |
| `/public/*` | none | categories, services, packages, vehicle-types, offers, banners, content, settings, reviews, availability |
| `/customer/*` | `customer` | profile, vehicles, bookings (+quote, pay, cancel, reschedule, invoice), reviews, insurance, notifications |
| `/admin/*` | staff+ | dashboard, bookings, calendar, walk-ins, catalogue, bays, hours, customers, payments, refunds, invoices, expenses, coupons, banners, reviews, CMS, media, settings, reports, users, audit logs |
| `/admin/insurance/*` | admin/manager/partner | enquiries, quotations*, policies*, renewals, claims, partners (*issuance partner-only) |
| `/media/{id}` | sanctum + policy | preview/download (private streamed) |
| `/webhooks/razorpay` | signature | payment & refund events |

## 5. Implementation plan (module order)

1. Foundation — migrations, models, seeders, auth (Sanctum), roles, audit logger, settings.
2. Media — CloudinaryService, verification command, media endpoints.
3. Catalogue — categories, services, packages, vehicle pricing, banners, offers, CMS.
4. Availability & bookings — engine, pricing, booking lifecycle, walk-ins, calendar.
5. Payments — Razorpay, refunds, invoices (PDF).
6. Insurance — enquiries, partners, quotes, policies, renewals, claims, reminders.
7. Ops — dashboard, reports & exports, expenses, coupons, reviews, notifications (mail/db/Pusher), scheduler.
8. customer-web — design system, pages wired to APIs.
9. admin-web — layout, RBAC menu, all modules wired.
10. Tests, Postman collection, env examples, setup & deployment docs.
