<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Vehicle extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['user_id', 'vehicle_type_id', 'make', 'model', 'year', 'registration_number', 'fuel_type',
        'color', 'vin', 'odometer_km', 'is_default'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'year' => 'integer', 'odometer_km' => 'integer'];
    }

    protected function registrationNumber(): Attribute
    {
        return Attribute::make(
            set: fn (string $v) => strtoupper(preg_replace('/[\s-]+/', '', $v)),
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Media::class, 'mediable');
    }
}
