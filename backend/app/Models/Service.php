<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Service extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['service_category_id', 'name', 'slug', 'short_description', 'description', 'features',
        'duration_minutes', 'base_price', 'tax_rate', 'image_id', 'is_featured', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['features' => 'array', 'base_price' => 'decimal:2', 'tax_rate' => 'decimal:2',
            'is_featured' => 'boolean', 'is_active' => 'boolean', 'duration_minutes' => 'integer'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ServicePrice::class);
    }

    public function packages(): BelongsToMany
    {
        return $this->belongsToMany(Package::class);
    }

    public function image(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'image_id');
    }
}
