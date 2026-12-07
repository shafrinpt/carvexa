<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InsuranceQuotation extends Model
{
    protected $fillable = ['reference', 'insurance_enquiry_id', 'insurance_policy_id', 'insurance_partner_id',
        'user_id', 'plan_name', 'coverage_type', 'idv_amount', 'premium_amount', 'tax_amount', 'total_premium',
        'add_ons', 'terms', 'valid_until', 'status', 'responded_at', 'created_by'];

    protected function casts(): array
    {
        return ['add_ons' => 'array', 'valid_until' => 'date', 'responded_at' => 'datetime',
            'idv_amount' => 'decimal:2', 'premium_amount' => 'decimal:2', 'tax_amount' => 'decimal:2',
            'total_premium' => 'decimal:2'];
    }

    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(InsuranceEnquiry::class, 'insurance_enquiry_id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(InsurancePolicy::class, 'insurance_policy_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(InsurancePartner::class, 'insurance_partner_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
