<?php

namespace Database\Seeders;

use App\Models\BusinessHour;
use App\Models\ServiceBay;
use App\Models\User;
use App\Models\VehicleType;
use Illuminate\Database\Seeder;

/** Minimum data needed for the platform to run. Safe to re-run. */
class CoreSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['Hatchback', 'hatchback', 1.00], ['Sedan', 'sedan', 1.15], ['Compact SUV', 'compact-suv', 1.25],
            ['SUV / MUV', 'suv', 1.40], ['Luxury', 'luxury', 1.80],
        ] as $i => [$name, $slug, $mult]) {
            VehicleType::updateOrCreate(['slug' => $slug], ['name' => $name, 'price_multiplier' => $mult, 'sort_order' => $i]);
        }

        foreach (range(0, 6) as $day) {
            BusinessHour::firstOrCreate(['day_of_week' => $day], $day === 0
                ? ['opens_at' => '10:00', 'closes_at' => '16:00', 'is_closed' => false]
                : ['opens_at' => '09:00', 'closes_at' => '19:00', 'is_closed' => false]);
        }

        if (! ServiceBay::exists()) {
            foreach ([['Wash Bay 1', 'W1'], ['Wash Bay 2', 'W2'], ['Service Bay 1', 'S1'], ['Service Bay 2', 'S2'], ['Detailing Studio', 'D1']] as $i => [$n, $c]) {
                ServiceBay::create(['name' => $n, 'code' => $c, 'sort_order' => $i]);
            }
        }

        $email = env('ADMIN_EMAIL', 'admin@carvexa.in');
        if (! User::where('email', $email)->exists()) {
            User::create([
                'name' => env('ADMIN_NAME', 'Carvexa Admin'),
                'email' => $email,
                'password' => env('ADMIN_PASSWORD', 'Carvexa@Admin2026'),
                'role' => User::ROLE_ADMIN,
                'email_verified_at' => now(),
            ]);
        }
    }
}
