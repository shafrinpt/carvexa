<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    protected $fillable = ['number', 'booking_id', 'user_id', 'issued_on', 'subtotal', 'discount_amount',
        'tax_amount', 'total_amount', 'snapshot'];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'snapshot' => 'array', 'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2', 'tax_amount' => 'decimal:2', 'total_amount' => 'decimal:2'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
