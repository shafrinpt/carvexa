<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingItem extends Model
{
    protected $attributes = ['quantity' => 1, 'discount_amount' => 0];

    protected $fillable = ['booking_id', 'item_type', 'service_id', 'package_id', 'name', 'quantity',
        'duration_minutes', 'unit_price', 'discount_amount', 'tax_rate', 'tax_amount', 'line_total'];

    protected function casts(): array
    {
        return ['unit_price' => 'decimal:2', 'discount_amount' => 'decimal:2', 'tax_rate' => 'decimal:2',
            'tax_amount' => 'decimal:2', 'line_total' => 'decimal:2'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class)->withTrashed();
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class)->withTrashed();
    }
}
