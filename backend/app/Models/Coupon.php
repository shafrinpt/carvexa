<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Coupon extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['code', 'title', 'description', 'discount_type', 'discount_value', 'max_discount',
        'min_order_amount', 'usage_limit', 'per_user_limit', 'starts_at', 'ends_at', 'is_public', 'image_id', 'is_active'];

    protected function casts(): array
    {
        return ['discount_value' => 'decimal:2', 'max_discount' => 'decimal:2', 'min_order_amount' => 'decimal:2',
            'starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_public' => 'boolean', 'is_active' => 'boolean'];
    }

    public function setCodeAttribute(string $v): void
    {
        $this->attributes['code'] = strtoupper(trim($v));
    }

    public function scopeCurrentlyValid($q)
    {
        return $q->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->where(fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'));
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    public function image(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'image_id');
    }
}
