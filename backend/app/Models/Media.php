<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Media extends Model
{
    use SoftDeletes;

    protected $table = 'media';

    protected $fillable = ['public_id', 'resource_type', 'delivery_type', 'visibility', 'folder', 'collection',
        'original_filename', 'mime_type', 'format', 'bytes', 'width', 'height', 'version', 'secure_url', 'alt_text',
        'mediable_type', 'mediable_id', 'uploaded_by'];

    /** Private media never expose Cloudinary identifiers or URLs to clients. */
    protected $hidden = ['public_id', 'folder', 'mediable_type', 'deleted_at'];

    protected $appends = ['url', 'thumbnail_url', 'download_url'];

    protected function casts(): array
    {
        return ['bytes' => 'integer', 'width' => 'integer', 'height' => 'integer'];
    }

    public function isPrivate(): bool
    {
        return $this->visibility === 'private';
    }

    public function getUrlAttribute(): ?string
    {
        return $this->isPrivate() ? null : $this->secure_url;
    }

    public function getThumbnailUrlAttribute(): ?string
    {
        if ($this->isPrivate() || ! $this->secure_url || $this->resource_type !== 'image') {
            return null;
        }

        return str_replace('/upload/', '/upload/c_fill,w_480,h_320,q_auto,f_auto/', $this->secure_url);
    }

    public function getDownloadUrlAttribute(): string
    {
        return url("/api/v1/media/{$this->id}/download");
    }

    public function mediable(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
