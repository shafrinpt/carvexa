<?php

namespace Tests;

use App\Contracts\PaymentGateway;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleType;
use App\Services\CloudinaryService;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\CoreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Fakes\FakeCloudinaryService;
use Tests\Fakes\FakePaymentGateway;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected FakePaymentGateway $gateway;

    protected FakeCloudinaryService $cloudinary;

    /** A Monday morning, before opening (09:00–19:00). */
    protected string $now = '2027-01-04 08:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse($this->now));
        Cache::flush();
        $this->seed([CoreSeeder::class, CatalogSeeder::class]);

        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);
        $this->cloudinary = $this->app->make(FakeCloudinaryService::class);
        $this->app->instance(CloudinaryService::class, $this->cloudinary);
    }

    protected function customer(array $attrs = []): User
    {
        return User::factory()->create(['role' => 'customer'] + $attrs);
    }

    protected function backoffice(string $role = 'admin', array $attrs = []): User
    {
        return User::factory()->create(['role' => $role] + $attrs);
    }

    protected function vehicleFor(User $user, string $type = 'sedan'): Vehicle
    {
        return $user->vehicles()->create([
            'vehicle_type_id' => VehicleType::where('slug', $type)->value('id'),
            'make' => 'Honda', 'model' => 'City', 'registration_number' => 'KA01'.strtoupper(substr(md5(uniqid()), 0, 2)).random_int(1000, 9999),
            'fuel_type' => 'petrol',
        ]);
    }

    protected function actingAsUser(User $user): static
    {
        Sanctum::actingAs($user);

        return $this;
    }
}
