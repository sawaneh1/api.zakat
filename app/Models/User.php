<?php

namespace App\Models;

use App\Support\CurrentCountry;
use Database\Factories\UserFactory;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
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
        'country_code',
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
    /** Runs one country: everything an admin can do, for that country only. */
    public const ROLE_COUNTRY_ADMIN = 'country_admin';
    /** The platform owner: every country. */
    public const ROLE_SUPER_ADMIN = 'super_admin';

    /**
     * Users are not hidden by CountryScope, because signing in has to find an
     * account wherever it is. Lists and route bindings filter explicitly.
     */
    protected static function booted(): void
    {
        static::creating(function (User $user) {
            $user->country_code ??= app(CurrentCountry::class)->codeOrDefault();
        });
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return $this->resolveRouteBindingQuery($this->newQuery()->inCurrentCountry(), $value, $field)->first();
    }

    public function scopeInCurrentCountry(Builder $query): Builder
    {
        $code = app(CurrentCountry::class)->code();

        return $code === null ? $query : $query->where('country_code', $code);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'country_code', 'code');
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, [self::ROLE_SUPER_ADMIN, self::ROLE_COUNTRY_ADMIN], true);
    }

    /** True when this admin is responsible for the given country. */
    public function administers(?string $countryCode): bool
    {
        return $this->isSuperAdmin()
            || ($this->role === self::ROLE_COUNTRY_ADMIN && $countryCode !== null && $this->country_code === $countryCode);
    }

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
