<?php

namespace Database\Seeders;

use App\Models\Banner;
use App\Models\Coupon;
use App\Models\Package;
use App\Models\Service;
use App\Models\ServiceBay;
use App\Models\ServiceCategory;
use App\Models\VehicleType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        if (ServiceCategory::exists()) {
            return;
        }

        $catalog = [
            ['Car Wash', 'Sparkling clean, inside and out', 'Droplets', [
                ['Express Exterior Wash', 'Foam wash, rinse and hand dry', 30, 399, ['pH-neutral snow foam', 'Wheel & tyre clean', 'Microfibre hand dry'], true],
                ['Premium Wash & Vacuum', 'Exterior wash with interior vacuum and dashboard dressing', 60, 799, ['Snow foam wash', 'Full interior vacuum', 'Dashboard polish', 'Glass cleaning'], true],
                ['Underbody Wash', 'High-pressure underbody cleaning', 30, 499, ['Chassis rinse', 'Mud & salt removal'], false],
            ]],
            ['Detailing', 'Showroom shine that lasts', 'Sparkles', [
                ['Interior Deep Cleaning', 'Seats, roof liner, carpets shampooed and steamed', 180, 2999, ['Fabric/leather shampoo', 'Steam sanitisation', 'Odour removal'], true],
                ['Paint Polish & Wax', 'Machine polish to remove swirls with carnauba wax', 180, 3499, ['Single-stage machine polish', 'Carnauba wax', 'Trim restoration'], false],
                ['Ceramic Coating (9H)', 'Long-lasting hydrophobic ceramic protection', 360, 18999, ['Paint correction', '9H ceramic layer', '3-year durability'], true],
            ]],
            ['Maintenance', 'Periodic service by certified technicians', 'Wrench', [
                ['Periodic Service', 'Engine oil, filters and 50-point inspection', 180, 3999, ['Engine oil replacement', 'Oil & air filter', '50-point inspection', 'Top-ups'], true],
                ['Brake Service', 'Brake pad inspection, cleaning and fluid top-up', 90, 1499, ['Pad inspection', 'Disc cleaning', 'Brake fluid top-up'], false],
                ['Battery Check & Replacement', 'Battery health test and terminal service', 30, 299, ['Load test', 'Terminal cleaning'], false],
            ]],
            ['AC Service', 'Stay cool on every drive', 'Snowflake', [
                ['AC Gas Top-up & Service', 'Gas top-up, cabin filter and vent cleaning', 90, 1999, ['Leak test', 'Gas top-up', 'Cabin filter clean'], true],
                ['AC Disinfection', 'Anti-bacterial evaporator treatment', 45, 899, ['Evaporator foam', 'Vent sanitisation'], false],
            ]],
            ['Tyres & Wheels', 'Balanced, aligned and road-ready', 'CircleDot', [
                ['Wheel Alignment', 'Computerised 3D wheel alignment', 45, 799, ['3D alignment', 'Steering centring'], false],
                ['Wheel Balancing', 'Balancing for all four wheels', 45, 599, ['Dynamic balancing', 'Weight replacement'], false],
            ]],
        ];

        $types = VehicleType::all()->keyBy('slug');
        foreach ($catalog as $ci => [$catName, $tagline, $icon, $services]) {
            $cat = ServiceCategory::create(['name' => $catName, 'slug' => Str::slug($catName), 'tagline' => $tagline, 'icon' => $icon,
                'description' => "{$catName} services at Carvexa — {$tagline}.", 'sort_order' => $ci]);
            foreach ($services as $si => [$name, $short, $mins, $price, $features, $featured]) {
                $svc = Service::create([
                    'service_category_id' => $cat->id, 'name' => $name, 'slug' => Str::slug($name), 'short_description' => $short,
                    'description' => $short.'. Performed by trained Carvexa technicians using professional-grade products.',
                    'features' => $features, 'duration_minutes' => $mins, 'base_price' => $price, 'tax_rate' => 18,
                    'is_featured' => $featured, 'sort_order' => $si,
                ]);
                // Explicit SUV and luxury pricing; other types fall back to the multiplier.
                $svc->prices()->create(['vehicle_type_id' => $types['suv']->id, 'price' => round($price * 1.4 / 10) * 10 - 1]);
                $svc->prices()->create(['vehicle_type_id' => $types['luxury']->id, 'price' => round($price * 1.8 / 10) * 10 - 1, 'duration_minutes' => (int) ($mins * 1.25)]);
            }
        }

        // Category capabilities for bays
        $bays = ServiceBay::all()->keyBy('code');
        $cats = ServiceCategory::all()->keyBy('slug');
        $bays['W1']?->categories()->sync([$cats['car-wash']->id]);
        $bays['W2']?->categories()->sync([$cats['car-wash']->id, $cats['detailing']->id]);
        $bays['D1']?->categories()->sync([$cats['detailing']->id, $cats['car-wash']->id]);

        $pkgs = [
            ['Essential Care', 'Periodic service with a premium wash', ['periodic-service', 'premium-wash-vacuum'], 4499, 240, false],
            ['Monsoon Ready', 'Brakes, AC, alignment and underbody protection', ['brake-service', 'ac-gas-top-up-service', 'wheel-alignment', 'underbody-wash'], 4299, 270, true],
            ['Showroom Shine', 'Interior deep clean plus paint polish & wax', ['interior-deep-cleaning', 'paint-polish-wax', 'premium-wash-vacuum'], 6499, 360, true],
        ];
        foreach ($pkgs as $i => [$name, $short, $slugs, $price, $mins, $featured]) {
            $p = Package::create(['name' => $name, 'slug' => Str::slug($name), 'short_description' => $short, 'description' => $short.'. Save more by bundling.',
                'base_price' => $price, 'tax_rate' => 18, 'duration_minutes' => $mins, 'is_featured' => $featured, 'sort_order' => $i]);
            $p->services()->sync(Service::whereIn('slug', $slugs)->pluck('id'));
            $p->prices()->create(['vehicle_type_id' => $types['suv']->id, 'price' => round($price * 1.35 / 10) * 10 - 1]);
        }

        Coupon::create(['code' => 'WELCOME20', 'title' => '20% off your first service', 'description' => 'Up to ₹500 off on any service.',
            'discount_type' => 'percent', 'discount_value' => 20, 'max_discount' => 500, 'min_order_amount' => 499, 'per_user_limit' => 1, 'is_public' => true]);
        Coupon::create(['code' => 'SHINE500', 'title' => '₹500 off detailing', 'description' => 'Flat ₹500 off on orders above ₹2,999.',
            'discount_type' => 'fixed', 'discount_value' => 500, 'min_order_amount' => 2999, 'is_public' => true, 'ends_at' => now()->addMonths(3)]);

        Banner::create(['title' => 'Everything your car needs.', 'subtitle' => 'Wash, detailing, maintenance and insurance — booked in 60 seconds.',
            'cta_label' => 'Book a service', 'cta_url' => '/book', 'placement' => 'home_hero', 'sort_order' => 0]);
        Banner::create(['title' => 'Monsoon Ready package', 'subtitle' => 'Brakes, AC, alignment & underbody — one visit.',
            'cta_label' => 'View package', 'cta_url' => '/packages/monsoon-ready', 'placement' => 'home_promo', 'sort_order' => 0]);
    }
}
