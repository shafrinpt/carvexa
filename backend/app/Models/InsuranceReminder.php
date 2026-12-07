<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InsuranceReminder extends Model
{
    public $timestamps = false;

    protected $fillable = ['insurance_policy_id', 'days_before', 'sent_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }
}
