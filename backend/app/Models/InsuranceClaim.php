<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class InsuranceClaim extends Model
{
    protected $fillable = ['reference', 'insurance_policy_id', 'user_id', 'insurance_partner_id', 'claim_type',
        'incident_date', 'incident_location', 'description', 'estimated_amount', 'insurer_claim_number', 'status',
        'assistance_notes'];

    protected function casts(): array
    {
        return ['incident_date' => 'date', 'estimated_amount' => 'decimal:2'];
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(InsurancePolicy::class, 'insurance_policy_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Media::class, 'mediable');
    }
}
