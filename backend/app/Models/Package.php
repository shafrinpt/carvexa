<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Package extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'slug', 'short_description', 'description', 'base_price', 'tax_rate',
        'duration_minutes', 'validity_days', 'image_id', 'is_featured', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['base_price' => 'decimal:2', 'tax_rate' => 'decimal:2', 'is_featured' => 'boolean',
            'is_active' => 'boolean', 'duration_minutes' => 'integer'];
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class);
    }

    public function prices(): HasMany
    {
        return $this->hasMany(PackagePrice::class);
    }

    public function image(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'image_id');
    }
}
