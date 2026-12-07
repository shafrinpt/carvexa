<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    public const ROLE_CUSTOMER = 'customer';

    public const ROLE_STAFF = 'staff';

    public const ROLE_MANAGER = 'manager';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_PARTNER = 'insurance_partner';

    public const BACKOFFICE_ROLES = [self::ROLE_STAFF, self::ROLE_MANAGER, self::ROLE_ADMIN, self::ROLE_PARTNER];

    protected $attributes = ['role' => self::ROLE_CUSTOMER, 'is_active' => true, 'marketing_opt_in' => false];

    protected $fillable = [
        'name', 'email', 'phone', 'password', 'role', 'insurance_partner_id', 'address_line', 'city', 'state',
        'postal_code', 'is_active', 'marketing_opt_in', 'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'marketing_opt_in' => 'boolean',
        ];
    }

    public function setEmailAttribute(string $value): void
    {
        $this->attributes['email'] = strtolower(trim($value));
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isCustomer(): bool
    {
        return $this->role === self::ROLE_CUSTOMER;
    }

    public function isBackoffice(): bool
    {
        return in_array($this->role, self::BACKOFFICE_ROLES, true);
    }

    /** Partner user that may legally quote / issue policies right now. */
    public function isAuthorisedInsurancePartner(): bool
    {
        return $this->role === self::ROLE_PARTNER
            && $this->insurancePartner !== null
            && $this->insurancePartner->isAuthorised();
    }

    public function insurancePartner(): BelongsTo
    {
        return $this->belongsTo(InsurancePartner::class);
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function insurancePolicies(): HasMany
    {
        return $this->hasMany(InsurancePolicy::class);
    }

    public function receivesBroadcastNotificationsOn(): string
    {
        return 'users.'.$this->id;
    }
}
