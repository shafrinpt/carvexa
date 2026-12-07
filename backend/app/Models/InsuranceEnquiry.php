<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class InsuranceEnquiry extends Model
{
    protected $fillable = ['reference', 'user_id', 'vehicle_id', 'insurance_partner_id', 'enquiry_type',
        'coverage_type', 'add_ons', 'previous_insurer', 'had_claims_last_year', 'notes', 'status'];

    protected function casts(): array
    {
        return ['add_ons' => 'array', 'had_claims_last_year' => 'boolean'];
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

    public function quotations(): HasMany
    {
        return $this->hasMany(InsuranceQuotation::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Media::class, 'mediable');
    }
}
