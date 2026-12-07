<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServicePrice extends Model
{
    protected $fillable = ['service_id', 'vehicle_type_id', 'price', 'duration_minutes'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'duration_minutes' => 'integer'];
    }

    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class);
    }
}
