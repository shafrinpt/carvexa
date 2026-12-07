<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\Expense;
use App\Models\InsurancePartner;
use App\Models\InsurancePolicy;
use App\Models\Service;
use App\Models\ServiceBay;
use App\Models\User;
use App\Models\VehicleType;
use App\Services\InvoiceService;
use App\Support\Reference;
use Illuminate\Database\Seeder;

/** Demo accounts and history so dashboards/reports have data in development. */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (User::where('email', 'customer@carvexa.in')->exists()) {
            return;
        }

        $partner = InsurancePartner::create(['name' => 'Suraksha General Insurance', 'slug' => 'suraksha-general', 'licence_number' => 'IRDAI-DEMO-0001',
            'licence_valid_until' => now()->addYears(2), 'contact_email' => 'partners@suraksha.example', 'is_verified' => true, 'is_active' => true,
            'description' => 'Demo insurance partner (replace with your real, licensed partner).']);

        User::create(['name' => 'Meera Manager', 'email' => 'manager@carvexa.in', 'password' => 'Carvexa@Demo2026', 'role' => 'manager', 'phone' => '9000000002']);
        User::create(['name' => 'Sameer Staff', 'email' => 'staff@carvexa.in', 'password' => 'Carvexa@Demo2026', 'role' => 'staff', 'phone' => '9000000003']);
        User::create(['name' => 'Priya (Suraksha)', 'email' => 'partner@carvexa.in', 'password' => 'Carvexa@Demo2026', 'role' => 'insurance_partner',
            'insurance_partner_id' => $partner->id, 'phone' => '9000000004']);

        $customer = User::create(['name' => 'Arjun Rao', 'email' => 'customer@carvexa.in', 'password' => 'Carvexa@Demo2026', 'role' => 'customer',
            'phone' => '9000000010', 'address_line' => '24, 4th Cross, HSR Layout', 'city' => 'Bengaluru', 'state' => 'Karnataka', 'postal_code' => '560102']);
        $sedan = VehicleType::where('slug', 'sedan')->first();
        $suv = VehicleType::where('slug', 'suv')->first();
        $car1 = $customer->vehicles()->create(['vehicle_type_id' => $sedan->id, 'make' => 'Honda', 'model' => 'City', 'year' => 2022,
            'registration_number' => 'KA01AB1234', 'fuel_type' => 'petrol', 'color' => 'Platinum White', 'is_default' => true]);
        $customer->vehicles()->create(['vehicle_type_id' => $suv->id, 'make' => 'Mahindra', 'model' => 'XUV700', 'year' => 2024,
            'registration_number' => 'KA05MN4321', 'fuel_type' => 'diesel', 'color' => 'Midnight Black']);

        InsurancePolicy::create(['user_id' => $customer->id, 'vehicle_id' => $car1->id, 'source' => 'external', 'insurer_name' => 'ACME General',
            'policy_number' => 'ACME-778812', 'coverage_type' => 'comprehensive', 'start_date' => now()->subYear()->addDays(20),
            'end_date' => now()->addDays(19), 'premium_amount' => 14250, 'idv_amount' => 640000, 'status' => 'active']);

        // A few completed bookings over the last weeks for analytics.
        $bay = ServiceBay::where('code', 'S1')->first();
        $invoices = app(InvoiceService::class);
        $services = Service::whereIn('slug', ['periodic-service', 'premium-wash-vacuum', 'ac-gas-top-up-service', 'interior-deep-cleaning'])->get();
        foreach (range(1, 8) as $i) {
            $svc = $services[$i % $services->count()];
            $start = now()->subDays($i * 3)->setTime(10 + ($i % 6), 0);
            $price = round((float) $svc->base_price * 1.15, 2);
            $tax = round($price * 0.18, 2);
            $b = Booking::create(['reference' => Reference::unique('CVX', Booking::class), 'user_id' => $customer->id, 'vehicle_id' => $car1->id,
                'service_bay_id' => $bay->id, 'source' => $i % 3 === 0 ? 'walk_in' : 'online', 'status' => 'completed', 'payment_status' => 'paid',
                'payment_preference' => 'online', 'scheduled_start' => $start, 'scheduled_end' => $start->copy()->addMinutes($svc->duration_minutes),
                'duration_minutes' => $svc->duration_minutes, 'subtotal' => $price, 'tax_amount' => $tax, 'total_amount' => $price + $tax,
                'completed_at' => $start->copy()->addMinutes($svc->duration_minutes)]);
            $b->items()->create(['item_type' => 'service', 'service_id' => $svc->id, 'name' => $svc->name, 'duration_minutes' => $svc->duration_minutes,
                'unit_price' => $price, 'tax_rate' => 18, 'tax_amount' => $tax, 'line_total' => $price + $tax]);
            $b->statusHistory()->create(['to_status' => 'completed', 'note' => 'Seeded history']);
            $b->payments()->create(['user_id' => $customer->id, 'method' => $i % 3 === 0 ? 'cash' : 'upi', 'amount' => $price + $tax, 'status' => 'paid',
                'paid_at' => $start, 'verified_at' => $start]);
            $invoices->ensureFor($b);
            if ($i <= 3) {
                $b->review()->create(['user_id' => $customer->id, 'rating' => 5 - ($i % 2), 'title' => ['Spotless finish', 'Super quick service', 'Very professional'][$i - 1],
                    'comment' => 'Transparent pricing and the live tracking was really handy. Highly recommend Carvexa.', 'status' => 'approved', 'is_featured' => true]);
            }
        }

        foreach ([['Consumables', 'Car shampoo & wax stock', 8400], ['Utilities', 'Electricity bill', 12650], ['Salaries', 'Technician advance', 25000], ['Maintenance', 'Pressure washer repair', 3200]] as $i => [$cat, $title, $amt]) {
            Expense::create(['category' => $cat, 'title' => $title, 'amount' => $amt, 'expense_date' => now()->subDays($i * 5), 'payment_method' => 'bank_transfer']);
        }
    }
}
