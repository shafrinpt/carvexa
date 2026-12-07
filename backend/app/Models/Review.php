<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Review extends Model
{
    use HasFactory;

    protected $fillable = ['booking_id', 'user_id', 'rating', 'title', 'comment', 'status', 'admin_reply', 'is_featured'];

    protected function casts(): array
    {
        return ['rating' => 'integer', 'is_featured' => 'boolean'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed()->select(['id', 'name', 'city']);
    }
}
