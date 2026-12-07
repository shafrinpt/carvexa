<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Booking extends Model
{
    use HasFactory;

    /** Statuses that occupy a bay and therefore block availability. */
    public const BLOCKING_STATUSES = ['pending', 'confirmed', 'in_progress'];

    public const TRANSITIONS = [
        'pending' => ['confirmed', 'cancelled', 'no_show'],
        'confirmed' => ['in_progress', 'cancelled', 'no_show'],
        'in_progress' => ['completed'],
        'completed' => [],
        'cancelled' => [],
        'no_show' => [],
    ];

    protected $attributes = [
        'status' => 'pending', 'payment_status' => 'unpaid', 'source' => 'online', 'payment_preference' => 'online',
        'discount_amount' => 0, 'tax_amount' => 0, 'refunded_amount' => 0, 'reschedule_count' => 0,
    ];

    protected $fillable = ['reference', 'user_id', 'vehicle_id', 'service_bay_id', 'coupon_id', 'source', 'status',
        'payment_status', 'payment_preference', 'scheduled_start', 'scheduled_end', 'duration_minutes', 'subtotal',
        'discount_amount', 'tax_amount', 'total_amount', 'refunded_amount', 'customer_notes', 'internal_notes',
        'reschedule_count', 'started_at', 'completed_at', 'cancelled_at', 'cancellation_reason', 'created_by'];

    protected function casts(): array
    {
        return [
            'scheduled_start' => 'datetime', 'scheduled_end' => 'datetime', 'started_at' => 'datetime',
            'completed_at' => 'datetime', 'cancelled_at' => 'datetime', 'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2', 'tax_amount' => 'decimal:2', 'total_amount' => 'decimal:2',
            'refunded_amount' => 'decimal:2', 'duration_minutes' => 'integer', 'reschedule_count' => 'integer',
        ];
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::BLOCKING_STATUSES, true);
    }

    public function amountPaid(): float
    {
        return (float) $this->payments()->whereIn('status', ['paid', 'partially_refunded', 'refunded'])->sum('amount');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    public function bay(): BelongsTo
    {
        return $this->belongsTo(ServiceBay::class, 'service_bay_id');
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(BookingItem::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(BookingStatusHistory::class)->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }
}
