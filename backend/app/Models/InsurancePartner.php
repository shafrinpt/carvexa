<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class InsurancePartner extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'slug', 'licence_number', 'licence_valid_until', 'contact_email', 'contact_phone',
        'website', 'description', 'is_verified', 'is_active'];

    protected function casts(): array
    {
        return ['licence_valid_until' => 'date', 'is_verified' => 'boolean', 'is_active' => 'boolean'];
    }

    protected $appends = ['is_authorised'];

    public function isAuthorised(): bool
    {
        return $this->is_active && $this->is_verified && $this->licence_valid_until?->endOfDay()->isFuture();
    }

    public function getIsAuthorisedAttribute(): bool
    {
        return $this->isAuthorised();
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function policies(): HasMany
    {
        return $this->hasMany(InsurancePolicy::class);
    }
}
