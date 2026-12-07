<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class InsurancePolicy extends Model
{
    use SoftDeletes;

    protected $fillable = ['user_id', 'vehicle_id', 'insurance_partner_id', 'source', 'insurer_name', 'policy_number',
        'coverage_type', 'start_date', 'end_date', 'premium_amount', 'idv_amount', 'status', 'issued_by'];

    protected $appends = ['days_to_expiry'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'premium_amount' => 'decimal:2', 'idv_amount' => 'decimal:2'];
    }

    public function getDaysToExpiryAttribute(): ?int
    {
        return $this->end_date ? (int) now()->startOfDay()->diffInDays($this->end_date->startOfDay(), false) : null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(InsurancePartner::class, 'insurance_partner_id');
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Media::class, 'mediable');
    }

    public function claims(): HasMany
    {
        return $this->hasMany(InsuranceClaim::class);
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(InsuranceReminder::class);
    }

    public function renewalRequests(): HasMany
    {
        return $this->hasMany(InsuranceRenewalRequest::class);
    }
}
