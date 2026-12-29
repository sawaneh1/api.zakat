<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCountry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CollectionRequest extends Model
{
    use BelongsToCountry, HasFactory, HasUuids;

    public const METHOD_PICKUP = 'pickup';
    public const METHOD_SELF_DELIVERY = 'self_delivery';

    public const STATUS_REQUESTED = 'requested';
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COLLECTED = 'collected';
    public const STATUS_RECEIVED = 'received';
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_DISTRIBUTED = 'distributed';
    public const STATUS_CANCELLED = 'cancelled';

    /** Allowed status transitions (the collection state machine). */
    public const TRANSITIONS = [
        self::STATUS_REQUESTED => [self::STATUS_SCHEDULED, self::STATUS_RECEIVED, self::STATUS_CANCELLED],
        self::STATUS_SCHEDULED => [self::STATUS_IN_PROGRESS, self::STATUS_CANCELLED],
        self::STATUS_IN_PROGRESS => [self::STATUS_COLLECTED, self::STATUS_CANCELLED],
        self::STATUS_COLLECTED => [self::STATUS_RECEIVED],
        self::STATUS_RECEIVED => [self::STATUS_VERIFIED],
        self::STATUS_VERIFIED => [self::STATUS_DISTRIBUTED],
        self::STATUS_DISTRIBUTED => [],
        self::STATUS_CANCELLED => [],
    ];

    protected $fillable = [
        'reference', 'organization_id', 'collection_center_id', 'user_id', 'guest_name',
        'contact_phone', 'contact_alt', 'zakat_calculation_id', 'method', 'goods',
        'address', 'latitude', 'longitude', 'location_notes', 'preferred_date',
        'preferred_time_slot', 'notes', 'status', 'assigned_collector_id', 'scheduled_at',
        'estimated_weight', 'estimated_value', 'collector_notes', 'collected_at',
        'collector_confirmed_at', 'payer_confirmed_at', 'received_at', 'verified_at',
        'verified_by', 'distributed_at', 'confirmation_method', 'confirmation_otp',
        'confirmation_otp_expires_at', 'confirmation_signature',
    ];

    /** Never expose the hashed OTP. */
    protected $hidden = ['confirmation_otp'];

    protected function casts(): array
    {
        return [
            'goods' => 'array',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'preferred_date' => 'date',
            'estimated_weight' => 'decimal:2',
            'estimated_value' => 'decimal:2',
            'scheduled_at' => 'datetime',
            'collected_at' => 'datetime',
            'collector_confirmed_at' => 'datetime',
            'payer_confirmed_at' => 'datetime',
            'received_at' => 'datetime',
            'verified_at' => 'datetime',
            'distributed_at' => 'datetime',
            'confirmation_otp_expires_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'id';
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(CollectionCenter::class, 'collection_center_id');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_collector_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(CollectionPhoto::class);
    }

    public function scopeForOrganization(Builder $query, string $organizationId): Builder
    {
        return $query->where('organization_id', $organizationId);
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }

    public function parentCountryCode(): ?string
    {
        return static::countryOf(Organization::class, $this->organization_id);
    }
}
