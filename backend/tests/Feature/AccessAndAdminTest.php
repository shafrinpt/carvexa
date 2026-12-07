<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Service;
use App\Models\User;
use App\Models\VehicleType;
use Database\Seeders\DemoSeeder;
use Tests\TestCase;

class AccessAndAdminTest extends TestCase
{
    public function test_registration_and_portal_separated_login(): void
    {
        $this->postJson('/api/v1/auth/register', ['name' => 'New User', 'email' => 'New@Example.com', 'phone' => '9876543210',
            'password' => 'secret123', 'password_confirmation' => 'secret123'])->assertCreated()->assertJsonPath('data.user.role', 'customer');
        $this->assertDatabaseHas('users', ['email' => 'new@example.com']);

        $this->postJson('/api/v1/auth/login', ['email' => 'new@example.com', 'password' => 'secret123', 'portal' => 'admin'])->assertStatus(422);
        $this->postJson('/api/v1/auth/login', ['email' => 'new@example.com', 'password' => 'secret123', 'portal' => 'customer'])->assertOk()
            ->assertJsonStructure(['data' => ['token', 'user']]);
        $this->postJson('/api/v1/auth/login', ['email' => 'admin@carvexa.in', 'password' => 'Carvexa@Admin2026', 'portal' => 'customer'])->assertStatus(422);
        $this->postJson('/api/v1/auth/login', ['email' => 'admin@carvexa.in', 'password' => 'Carvexa@Admin2026', 'portal' => 'admin'])->assertOk();
        $this->assertTrue(AuditLog::where('action', 'auth.login')->exists());
    }

    public function test_deactivated_users_are_locked_out(): void
    {
        $u = $this->customer(['is_active' => false]);
        $this->actingAsUser($u)->getJson('/api/v1/auth/me')->assertForbidden();
    }

    public function test_role_based_authorisation(): void
    {
        $this->actingAsUser($this->customer())->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $this->getJson('/api/v1/admin/dashboard')->assertForbidden();

        $staff = $this->backoffice('staff');
        $this->actingAsUser($staff)->getJson('/api/v1/admin/dashboard')->assertOk();
        $this->getJson('/api/v1/admin/settings')->assertForbidden();
        $this->getJson('/api/v1/admin/payments')->assertForbidden();
        $this->getJson('/api/v1/admin/staff')->assertForbidden();
        $this->postJson('/api/v1/customer/bookings/quote', [])->assertForbidden();

        $manager = $this->backoffice('manager');
        $this->actingAsUser($manager)->putJson('/api/v1/admin/settings', ['settings' => ['booking.max_reschedules' => 5]])->assertForbidden();
        $this->putJson('/api/v1/admin/settings', ['settings' => ['content.about' => ['title' => 'Hi', 'body' => 'There']]])->assertOk();
        $this->getJson('/api/v1/admin/staff')->assertForbidden();

        $this->actingAsUser($this->backoffice('admin'))->putJson('/api/v1/admin/settings', ['settings' => ['booking.max_reschedules' => 5]])->assertOk();
        $this->putJson('/api/v1/admin/settings', ['settings' => ['cloudinary.private_verified' => true]])->assertStatus(422);
        $this->putJson('/api/v1/admin/settings', ['settings' => ['booking.partial_refund_percent' => 150]])->assertStatus(422);
    }

    public function test_admin_changes_are_reflected_on_the_customer_website(): void
    {
        $this->actingAsUser($this->backoffice('manager'));
        $service = Service::where('slug', 'express-exterior-wash')->first();
        $sedan = VehicleType::where('slug', 'sedan')->value('id');

        $this->putJson("/api/v1/admin/catalog/services/{$service->id}", [
            'service_category_id' => $service->service_category_id, 'name' => 'Express Foam Wash', 'duration_minutes' => 40,
            'base_price' => 449, 'tax_rate' => 18, 'is_active' => true, 'is_featured' => true,
            'prices' => [['vehicle_type_id' => $sedan, 'price' => 499]],
        ])->assertOk();
        $this->putJson('/api/v1/admin/settings', ['settings' => ['content.home_hero' => ['title' => 'Shine on', 'subtitle' => 'x']]])->assertOk();

        $this->app['auth']->forgetGuards();
        $res = $this->getJson('/api/v1/public/services/'.$service->slug)->assertOk();
        $this->assertSame('Express Foam Wash', $res->json('data.name'));
        $this->assertEquals(499, (float) collect($res->json('data.prices'))->firstWhere('vehicle_type_id', $sedan)['price']);
        $this->assertSame('Shine on', $this->getJson('/api/v1/public/home')->json('data.settings')['content.home_hero']['title']);

        $this->actingAsUser($this->backoffice('manager'))->deleteJson("/api/v1/admin/catalog/services/{$service->id}")->assertOk();
        $this->getJson('/api/v1/public/services/'.$service->slug)->assertNotFound();
    }

    public function test_reports_render_and_export_in_all_formats(): void
    {
        $this->seed(DemoSeeder::class);
        $this->actingAsUser($this->backoffice('manager'));
        $q = '?from='.now()->subMonth()->toDateString().'&to='.now()->toDateString();
        foreach (['revenue', 'bookings', 'services', 'expenses', 'profit_loss', 'insurance', 'customers'] as $type) {
            $this->getJson("/api/v1/admin/reports/{$type}{$q}")->assertOk()->assertJsonStructure(['data' => ['columns', 'rows', 'summary']]);
        }
        $this->get("/api/v1/admin/reports/revenue/export{$q}&format=csv")->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->get("/api/v1/admin/reports/bookings/export{$q}&format=xlsx")->assertOk();
        $this->get("/api/v1/admin/reports/services/export{$q}&format=pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->getJson('/api/v1/admin/reports/nope'.$q)->assertStatus(422);

        $dash = $this->getJson('/api/v1/admin/dashboard')->assertOk();
        $this->assertCount(30, $dash->json('data.trend'));
    }

    public function test_walk_in_can_create_customer_and_vehicle_inline_and_take_payment(): void
    {
        $this->actingAsUser($this->backoffice('staff'));
        $res = $this->postJson('/api/v1/admin/bookings/walk-in', [
            'customer' => ['name' => 'Walk In', 'phone' => '9123456780', 'email' => 'walkin@example.com'],
            'vehicle' => ['vehicle_type_id' => VehicleType::where('slug', 'hatchback')->value('id'), 'make' => 'Maruti', 'model' => 'Swift', 'registration_number' => 'ka 03 mm 1111'],
            'service_ids' => [Service::where('slug', 'express-exterior-wash')->value('id')],
            'scheduled_start' => '2027-01-04 09:00:00', 'start_now' => true,
            'payment' => ['method' => 'upi', 'amount' => 470.82],
        ])->assertCreated();
        $this->assertSame('in_progress', $res->json('data.status'));
        $this->assertSame('paid', $res->json('data.payment_status'));
        $this->assertSame('walk_in', $res->json('data.source'));
        $this->assertDatabaseHas('vehicles', ['registration_number' => 'KA03MM1111']);
        $this->assertSame('customer', User::where('email', 'walkin@example.com')->value('role'));
    }
}
