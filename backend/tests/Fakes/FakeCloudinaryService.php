<?php

namespace Tests\Fakes;

use App\Models\Media;
use App\Services\CloudinaryService;
use Illuminate\Support\Str;

/** Cloudinary double: no network, records calls. */
class FakeCloudinaryService extends CloudinaryService
{
    public array $uploads = [];

    public array $destroyed = [];

    protected function rawUpload(string $path, array $options): array
    {
        $this->uploads[] = $options;
        $publicId = $options['folder'].'/'.($options['public_id'] ?? Str::uuid());

        return [
            'public_id' => $publicId, 'resource_type' => $options['resource_type'], 'type' => $options['type'],
            'format' => 'png', 'bytes' => filesize($path), 'width' => 10, 'height' => 10, 'version' => 1,
            'secure_url' => "https://res.cloudinary.com/test-cloud/{$options['resource_type']}/{$options['type']}/v1/{$publicId}",
        ];
    }

    protected function destroyRemote(string $publicId, string $resourceType, string $type): void
    {
        $this->destroyed[] = $publicId;
    }

    public function fetchOriginal(Media $media): array
    {
        return ['body' => 'FILE-'.$media->id, 'mime' => $media->mime_type ?? 'application/octet-stream', 'filename' => $media->original_filename];
    }
}
