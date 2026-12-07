<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Services\SettingsService;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class MediaTest extends TestCase
{
    public function test_private_uploads_are_blocked_until_cloudinary_private_delivery_is_verified(): void
    {
        $u = $this->customer();
        $v = $this->vehicleFor($u);
        $this->actingAsUser($u)->post('/api/v1/media', [
            'collection' => 'vehicle_rc', 'file' => UploadedFile::fake()->create('rc.pdf', 100, 'application/pdf'),
            'owner_type' => 'vehicle', 'owner_id' => $v->id,
        ], ['Accept' => 'application/json'])->assertStatus(503)->assertJsonPath('code', 'private_storage_unverified');
    }

    public function test_private_documents_are_never_exposed_and_only_owner_can_download(): void
    {
        app(SettingsService::class)->set('cloudinary.private_verified', true);
        [$owner, $other] = [$this->customer(), $this->customer()];
        $v = $this->vehicleFor($owner);

        $res = $this->actingAsUser($owner)->post('/api/v1/media', [
            'collection' => 'vehicle_rc', 'file' => UploadedFile::fake()->create('rc.pdf', 100, 'application/pdf'),
            'owner_type' => 'vehicle', 'owner_id' => $v->id,
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->assertNull($res->json('data.url'));
        $this->assertArrayNotHasKey('public_id', $res->json('data'));
        $this->assertSame('authenticated', $this->cloudinary->uploads[0]['type']);
        $id = $res->json('data.id');

        $this->get("/api/v1/media/{$id}/download")->assertOk()->assertHeader('cache-control', 'max-age=0, no-store, private');
        $this->actingAsUser($other)->get("/api/v1/media/{$id}/download")->assertNotFound();
        // Staff may view RC documents; insurance partners may not.
        $this->actingAsUser($this->backoffice('staff'))->get("/api/v1/media/{$id}/download")->assertOk();

        // Customers can't attach documents to someone else's vehicle, nor upload public site images.
        $this->actingAsUser($other)->post('/api/v1/media', ['collection' => 'vehicle_rc', 'file' => UploadedFile::fake()->create('rc.pdf', 10, 'application/pdf'),
            'owner_type' => 'vehicle', 'owner_id' => $v->id], ['Accept' => 'application/json'])->assertNotFound();
        $this->post('/api/v1/media', ['collection' => 'banner_image', 'file' => UploadedFile::fake()->image('b.png')], ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_file_validation_rejects_disallowed_types_and_sizes(): void
    {
        app(SettingsService::class)->set('cloudinary.private_verified', true);
        $this->actingAsUser($this->customer());
        $this->post('/api/v1/media', ['collection' => 'vehicle_rc', 'file' => UploadedFile::fake()->create('x.exe', 10, 'application/x-msdownload')],
            ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('file');
        $this->post('/api/v1/media', ['collection' => 'vehicle_rc', 'file' => UploadedFile::fake()->create('big.pdf', 20000, 'application/pdf')],
            ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_admin_can_upload_replace_and_delete_public_images(): void
    {
        $this->actingAsUser($this->backoffice('manager'));
        $res = $this->post('/api/v1/media', ['collection' => 'banner_image', 'file' => UploadedFile::fake()->image('hero.jpg', 1600, 900)], ['Accept' => 'application/json'])->assertCreated();
        $this->assertStringContainsString('/upload/', $res->json('data.url'));
        $id = $res->json('data.id');
        $this->post("/api/v1/media/{$id}/replace", ['file' => UploadedFile::fake()->image('hero2.jpg')], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.original_filename', 'hero2.jpg');
        $this->assertCount(1, $this->cloudinary->destroyed);
        $this->deleteJson("/api/v1/media/{$id}")->assertOk();
        $this->assertSoftDeleted(Media::class, ['id' => $id]);
    }
}
