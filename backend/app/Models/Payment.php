<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    protected $attributes = ['refunded_amount' => 0, 'currency' => 'INR'];

    protected $fillable = ['booking_id', 'user_id', 'method', 'gateway_order_id', 'gateway_payment_id',
        'gateway_signature', 'amount', 'currency', 'status', 'refunded_amount', 'paid_at', 'verified_at',
        'failure_reason', 'meta', 'recorded_by'];

    protected $hidden = ['gateway_signature'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'refunded_amount' => 'decimal:2', 'paid_at' => 'datetime',
            'verified_at' => 'datetime', 'meta' => 'array'];
    }

    public function refundableAmount(): float
    {
        return round((float) $this->amount - (float) $this->refunded_amount, 2);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }
}
