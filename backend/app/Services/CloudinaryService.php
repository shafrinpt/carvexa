<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Media;
use App\Models\User;
use Cloudinary\Api\Exception\NotAllowed;
use Cloudinary\Cloudinary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Reusable Cloudinary integration: uploads, previews/optimisation, replacement, deletion and original
 * downloads. Secrets are read only from the backend environment and never leave the server.
 */
class CloudinaryService
{
    private ?Cloudinary $client = null;

    public function __construct(private SettingsService $settings) {}

    public function isConfigured(): bool
    {
        $c = config('carvexa.cloudinary');

        return filled($c['cloud_name']) && filled($c['api_key']) && filled($c['api_secret']);
    }

    public function privateUploadsEnabled(): bool
    {
        return (bool) $this->settings->get('cloudinary.private_verified', false);
    }

    public function collectionConfig(string $collection): array
    {
        $cfg = config("carvexa.media_collections.$collection");
        if (! $cfg) {
            throw new BusinessRuleException("Unknown media collection [$collection].");
        }

        return $cfg;
    }

    public function upload(UploadedFile $file, string $collection, User $uploader, ?Model $owner = null, ?string $altText = null): Media
    {
        $cfg = $this->collectionConfig($collection);
        $private = $cfg['visibility'] === 'private';
        $this->guard($private);

        $resourceType = $this->resourceTypeFor($file);
        $folder = config('carvexa.cloudinary.root_folder').'/'.($private ? 'private' : 'public').'/'.$collection;
        $result = $this->rawUpload($file->getRealPath(), [
            'folder' => $folder,
            'public_id' => Str::uuid()->toString().($resourceType === 'raw' ? '.'.strtolower($file->getClientOriginalExtension()) : ''),
            'resource_type' => $resourceType,
            'type' => $private ? 'authenticated' : 'upload',
            'overwrite' => false,
        ]);

        return Media::create([
            'public_id' => $result['public_id'],
            'resource_type' => $result['resource_type'] ?? $resourceType,
            'delivery_type' => $private ? 'authenticated' : 'upload',
            'visibility' => $cfg['visibility'],
            'folder' => $folder,
            'collection' => $collection,
            'original_filename' => Str::limit($file->getClientOriginalName(), 250, ''),
            'mime_type' => $file->getMimeType(),
            'format' => $result['format'] ?? strtolower($file->getClientOriginalExtension()),
            'bytes' => $result['bytes'] ?? $file->getSize(),
            'width' => $result['width'] ?? null,
            'height' => $result['height'] ?? null,
            'version' => $result['version'] ?? null,
            'secure_url' => $private ? null : ($result['secure_url'] ?? null),
            'alt_text' => $altText,
            'mediable_type' => $owner?->getMorphClass(),
            'mediable_id' => $owner?->getKey(),
            'uploaded_by' => $uploader->id,
        ]);
    }

    /** Replaces the binary while keeping the same Media row (and therefore every reference to it). */
    public function replace(Media $media, UploadedFile $file, User $uploader): Media
    {
        $private = $media->isPrivate();
        $this->guard($private);
        $cfg = $this->collectionConfig($media->collection);
        $resourceType = $this->resourceTypeFor($file);
        $result = $this->rawUpload($file->getRealPath(), [
            'folder' => $media->folder,
            'public_id' => Str::uuid()->toString().($resourceType === 'raw' ? '.'.strtolower($file->getClientOriginalExtension()) : ''),
            'resource_type' => $resourceType,
            'type' => $private ? 'authenticated' : 'upload',
        ]);
        $oldPublicId = $media->public_id;
        $oldType = [$media->resource_type, $media->delivery_type];

        $media->update([
            'public_id' => $result['public_id'],
            'resource_type' => $result['resource_type'] ?? $resourceType,
            'original_filename' => Str::limit($file->getClientOriginalName(), 250, ''),
            'mime_type' => $file->getMimeType(),
            'format' => $result['format'] ?? strtolower($file->getClientOriginalExtension()),
            'bytes' => $result['bytes'] ?? $file->getSize(),
            'width' => $result['width'] ?? null,
            'height' => $result['height'] ?? null,
            'version' => $result['version'] ?? null,
            'secure_url' => $cfg['visibility'] === 'private' ? null : ($result['secure_url'] ?? null),
            'uploaded_by' => $uploader->id,
        ]);
        $this->destroyRemote($oldPublicId, $oldType[0], $oldType[1]);

        return $media->fresh();
    }

    public function delete(Media $media): void
    {
        $this->destroyRemote($media->public_id, $media->resource_type, $media->delivery_type);
        $media->delete();
    }

    /** Optimised delivery URL for public images (auto format/quality + optional resize). */
    public function previewUrl(Media $media, int $width = 1200, ?int $height = null, string $crop = 'limit'): ?string
    {
        if ($media->isPrivate() || ! $media->secure_url || $media->resource_type !== 'image') {
            return null;
        }
        $t = "c_{$crop},w_{$width}".($height ? ",h_{$height}" : '').',q_auto,f_auto';

        return str_replace('/upload/', "/upload/{$t}/", $media->secure_url);
    }

    /**
     * Fetches the ORIGINAL bytes server-side. Private files use a short-lived signed API download URL
     * that never leaves the backend.
     *
     * @return array{body:string, mime:string, filename:string}
     */
    public function fetchOriginal(Media $media): array
    {
        $url = $media->isPrivate() ? $this->privateDownloadUrl($media) : $media->secure_url;
        if (! $url) {
            throw new BusinessRuleException('File is not available.', 404);
        }
        $response = Http::timeout(30)->get($url);
        if (! $response->successful()) {
            throw new BusinessRuleException('Unable to retrieve the file from storage right now.', 502, 'storage_unavailable');
        }

        return [
            'body' => $response->body(),
            'mime' => $media->mime_type ?: ($response->header('Content-Type') ?: 'application/octet-stream'),
            'filename' => $media->original_filename,
        ];
    }

    public function privateDownloadUrl(Media $media): string
    {
        $format = $media->resource_type === 'raw' ? '' : (string) $media->format;

        return $this->client()->uploadApi()->privateDownloadUrl($media->public_id, $format, [
            'resource_type' => $media->resource_type,
            'type' => $media->delivery_type,
            'expires_at' => time() + (int) config('carvexa.cloudinary.private_url_ttl', 60),
        ]);
    }

    /**
     * End-to-end proof that confidential delivery works on this Cloudinary account:
     * authenticated upload → unsigned public URL must be blocked → signed server download must succeed → cleanup.
     */
    public function verifyPrivateDelivery(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'steps' => ['configured' => false], 'message' => 'Cloudinary credentials are missing in backend .env'];
        }

        $steps = [];
        $probe = tempnam(sys_get_temp_dir(), 'cvx').'.txt';
        $payload = 'carvexa-private-probe-'.Str::random(16);
        file_put_contents($probe, $payload);
        $publicId = config('carvexa.cloudinary.root_folder').'/private/_probe/'.Str::uuid().'.txt';

        try {
            $res = $this->client()->uploadApi()->upload($probe, ['public_id' => $publicId, 'resource_type' => 'raw', 'type' => 'authenticated']);
            $steps['authenticated_upload'] = ($res['type'] ?? null) === 'authenticated';

            $cloud = config('carvexa.cloudinary.cloud_name');
            $unsignedAuth = Http::timeout(15)->get("https://res.cloudinary.com/{$cloud}/raw/authenticated/{$publicId}");
            $unsignedPublic = Http::timeout(15)->get("https://res.cloudinary.com/{$cloud}/raw/upload/{$publicId}");
            $steps['unsigned_access_blocked'] = ! $unsignedAuth->successful() && ! $unsignedPublic->successful();

            $media = new Media(['public_id' => $publicId, 'resource_type' => 'raw', 'delivery_type' => 'authenticated', 'visibility' => 'private']);
            $signed = Http::timeout(15)->get($this->privateDownloadUrl($media));
            $steps['signed_server_download'] = $signed->successful() && $signed->body() === $payload;
        } catch (Throwable $e) {
            $steps['error'] = $e->getMessage();
        } finally {
            @unlink($probe);
            try {
                $this->destroyRemote($publicId, 'raw', 'authenticated');
                $steps['cleanup'] = true;
            } catch (Throwable) {
                $steps['cleanup'] = false;
            }
        }

        $ok = ($steps['authenticated_upload'] ?? false) && ($steps['unsigned_access_blocked'] ?? false) && ($steps['signed_server_download'] ?? false);
        $this->settings->set('cloudinary.private_verified', $ok);
        $this->settings->set('cloudinary.private_verified_at', now()->toIso8601String());

        return ['ok' => $ok, 'steps' => $steps, 'message' => $ok ? 'Private document delivery verified.' : 'Private delivery verification failed; confidential uploads remain disabled.'];
    }

    protected function rawUpload(string $path, array $options): array
    {
        try {
            return (array) $this->client()->uploadApi()->upload($path, $options)->getArrayCopy();
        } catch (NotAllowed $e) {
            report($e);
            throw new BusinessRuleException('Media storage rejected the upload: the Cloudinary API key lacks upload permission.', 503, 'storage_permission_denied');
        } catch (Throwable $e) {
            report($e);
            throw new BusinessRuleException('File upload failed. Please try again.', 502, 'upload_failed');
        }
    }

    protected function destroyRemote(string $publicId, string $resourceType, string $type): void
    {
        try {
            $this->client()->uploadApi()->destroy($publicId, ['resource_type' => $resourceType, 'type' => $type, 'invalidate' => true]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function guard(bool $private): void
    {
        if (! $this->isConfigured()) {
            throw new BusinessRuleException('Media storage is not configured.', 503, 'storage_unconfigured');
        }
        if ($private && ! $this->privateUploadsEnabled()) {
            throw new BusinessRuleException('Confidential document uploads are disabled until private delivery is verified (php artisan carvexa:cloudinary-verify).', 503, 'private_storage_unverified');
        }
    }

    private function resourceTypeFor(UploadedFile $file): string
    {
        return str_starts_with((string) $file->getMimeType(), 'image/') && $file->getMimeType() !== 'image/svg+xml' ? 'image' : 'raw';
    }

    protected function client(): Cloudinary
    {
        return $this->client ??= new Cloudinary([
            'cloud' => [
                'cloud_name' => config('carvexa.cloudinary.cloud_name'),
                'api_key' => config('carvexa.cloudinary.api_key'),
                'api_secret' => config('carvexa.cloudinary.api_secret'),
            ],
            'url' => ['secure' => true],
        ]);
    }
}
