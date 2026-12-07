<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VehicleType extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'slug', 'price_multiplier', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['price_multiplier' => 'decimal:2', 'is_active' => 'boolean'];
    }
}
