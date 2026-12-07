<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Key/value business settings & website content, editable from the admin portal.
 * Defaults guarantee the platform works on a fresh install.
 */
class SettingsService
{
    private const CACHE_KEY = 'carvexa.settings';

    public const DEFAULTS = [
        // group => [key => [default, is_public]]
        'business' => [
            'business.name' => ['Carvexa', true],
            'business.tagline' => ['Everything your car needs.', true],
            'business.email' => ['hello@carvexa.in', true],
            'business.phone' => ['+91 98765 43210', true],
            'business.whatsapp' => ['+91 98765 43210', true],
            'business.address' => ['12, Service Road, Indiranagar, Bengaluru 560038', true],
            'business.gstin' => ['', true],
            'business.currency' => ['INR', true],
            'business.map_url' => ['', true],
            'business.social' => [['instagram' => '', 'facebook' => '', 'youtube' => '', 'x' => ''], true],
        ],
        'booking' => [
            'booking.slot_interval_minutes' => [30, true],
            'booking.min_lead_minutes' => [60, true],
            'booking.max_advance_days' => [30, true],
            'booking.max_reschedules' => [2, true],
            'booking.reschedule_cutoff_hours' => [4, true],
            'booking.cancellation_cutoff_hours' => [2, true],
            'booking.full_refund_hours' => [24, true],
            'booking.partial_refund_percent' => [50, true],
            'booking.unpaid_hold_minutes' => [30, true],
            'booking.allow_pay_at_station' => [true, true],
        ],
        'insurance' => [
            'insurance.reminder_days' => [[30, 15, 7, 1], false],
            'insurance.enabled' => [true, true],
        ],
        'content' => [
            'content.home_hero' => [[
                'eyebrow' => 'Premium car care · Bengaluru',
                'title' => 'Everything your car needs.',
                'subtitle' => 'Washing, detailing, maintenance and insurance — booked in seconds, delivered by certified technicians.',
                'primary_cta' => 'Book a service',
                'secondary_cta' => 'Explore packages',
            ], true],
            'content.stats' => [[
                ['label' => 'Cars serviced', 'value' => '25,000+'],
                ['label' => 'Average rating', 'value' => '4.8/5'],
                ['label' => 'Certified technicians', 'value' => '40+'],
                ['label' => 'Insurance partners', 'value' => '12'],
            ], true],
            'content.why_us' => [[
                ['icon' => 'ShieldCheck', 'title' => 'Genuine parts', 'text' => 'OEM-grade parts and branded consumables with warranty.'],
                ['icon' => 'Clock', 'title' => 'On-time delivery', 'text' => 'Live bay tracking so you know exactly when your car is ready.'],
                ['icon' => 'BadgeIndianRupee', 'title' => 'Transparent pricing', 'text' => 'Prices by vehicle type — what you see is what you pay.'],
                ['icon' => 'Sparkles', 'title' => 'Detailing experts', 'text' => 'Ceramic, PPF and interior care by trained specialists.'],
            ], true],
            'content.about' => [[
                'title' => 'Built by people who love cars',
                'body' => 'Carvexa brings workshop-grade servicing, studio-grade detailing and hassle-free insurance under one roof.',
            ], true],
            'content.faqs' => [[
                ['q' => 'How long does a standard service take?', 'a' => 'Most periodic services are completed within 3–4 hours. You will see the exact duration while booking.'],
                ['q' => 'Can I reschedule my booking?', 'a' => 'Yes, from My Bookings up to the reschedule cut-off shown in your booking.'],
                ['q' => 'How do refunds work?', 'a' => 'Refunds follow our cancellation policy and are credited to the original payment method within 5–7 working days.'],
                ['q' => 'Do you sell insurance directly?', 'a' => 'Quotations and policies are issued only by our authorised, licensed insurance partners. We assist you end-to-end.'],
            ], true],
            'content.cancellation_policy' => ['Full refund if cancelled 24 hours or more before the slot; 50% refund up to 2 hours before; no refund after that.', true],
            'content.terms' => ['', true],
            'content.privacy' => ['', true],
        ],
        'system' => [
            'cloudinary.private_verified' => [false, false],
            'cloudinary.private_verified_at' => [null, false],
        ],
    ];

    public function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function () {
            $values = [];
            foreach (self::DEFAULTS as $group => $items) {
                foreach ($items as $key => [$default, $public]) {
                    $values[$key] = ['group' => $group, 'value' => $default, 'is_public' => $public];
                }
            }
            foreach (Setting::all() as $s) {
                $values[$s->key] = ['group' => $s->group, 'value' => $s->value, 'is_public' => $s->is_public];
            }

            return $values;
        });
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        return array_key_exists($key, $all) ? ($all[$key]['value'] ?? $default) : $default;
    }

    public function set(string $key, mixed $value): void
    {
        $known = $this->all()[$key] ?? null;
        Setting::updateOrCreate(['key' => $key], [
            'group' => $known['group'] ?? explode('.', $key)[0],
            'value' => $value,
            'is_public' => $known['is_public'] ?? false,
        ]);
        $this->flush();
    }

    public function public(): array
    {
        return collect($this->all())->filter(fn ($s) => $s['is_public'])->map(fn ($s) => $s['value'])->all();
    }

    public function grouped(): array
    {
        return collect($this->all())->groupBy('group', true)->map(
            fn ($items) => $items->map(fn ($s) => $s['value'])->all()
        )->all();
    }

    public function isKnown(string $key): bool
    {
        return array_key_exists($key, $this->all());
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
