<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuids, MustVerifyEmailTrait, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'role',
        'organization_id',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    // Roles (kept as constants for readability; validation lives in FormRequests).
    public const ROLE_DONOR = 'donor';
    public const ROLE_MOSQUE_ADMIN = 'mosque_admin';
    public const ROLE_INDIVIDUAL_SEEKER = 'individual_seeker';
    public const ROLE_ORG_ADMIN = 'org_admin';
    public const ROLE_COLLECTOR = 'collector';
    public const ROLE_SUPER_ADMIN = 'super_admin';

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    public function isOrgAdmin(): bool
    {
        return $this->role === self::ROLE_ORG_ADMIN;
    }

    public function isCollector(): bool
    {
        return $this->role === self::ROLE_COLLECTOR;
    }

    /** True when the user belongs to (and may act for) the given organization. */
    public function belongsToOrganization(string $organizationId): bool
    {
        return $this->organization_id === $organizationId;
    }

    public function mosques(): HasMany
    {
        return $this->hasMany(Mosque::class);
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class, 'owner_id');
    }

    public function zakatCalculations(): HasMany
    {
        return $this->hasMany(ZakatCalculation::class);
    }

    public function donations(): HasMany
    {
        return $this->hasMany(Donation::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
