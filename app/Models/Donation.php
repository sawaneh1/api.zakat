<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCountry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Donation extends Model
{
    use BelongsToCountry, HasFactory, HasUuids;

    public const TYPE_ZAKAT = 'zakat';
    public const TYPE_SADAQAH = 'sadaqah';
    /** Zakat al-Fitr: food (or its price) per person at the end of Ramadan, never part of yearly Zakat. */
    public const TYPE_FITR = 'fitr';
    public const TYPES = [self::TYPE_ZAKAT, self::TYPE_SADAQAH, self::TYPE_FITR];

    public const RECIPIENT_COUNCIL = 'council';
    public const RECIPIENT_SEEKER = 'seeker';
    public const RECIPIENT_MOSQUE_CAMPAIGN = 'mosque_campaign';
    public const RECIPIENT_SPLIT = 'split';
    public const RECIPIENT_GENERAL_FUND = 'general_fund';
    public const RECIPIENT_ORGANIZATION = 'organization';

    public const STATUS_PENDING = 'pending';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_REFUNDED = 'refunded';

    protected $fillable = [
        'user_id',
        'guest_name',
        'is_anonymous',
        'donation_type',
        'fitr_people',
        'fitr_food_kg',
        'zakat_calculation_id',
        'recipient_type',
        'campaign_id',
        'organization_id',
        'amount',
        'currency',
        'payment_method',
        'payment_provider_ref',
        'payment_checkout_url',
        'payment_transaction_id',
        'provider_fee',
        'status',
        'is_recurring',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'provider_fee' => 'decimal:2',
            'fitr_people' => 'integer',
            'fitr_food_kg' => 'decimal:2',
            'is_anonymous' => 'boolean',
            'is_recurring' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function zakatCalculation(): BelongsTo
    {
        return $this->belongsTo(ZakatCalculation::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** The organization the donor chose, or that took the cash. */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function splits(): HasMany
    {
        return $this->hasMany(DonationSplit::class);
    }

    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_COMPLETED);
    }

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('donation_type', $type);
    }

    /**
     * The public-facing donor name, honoring anonymity. Simple accessor only —
     * no business logic. Anonymous always wins over any supplied guest_name.
     */
    public function displayName(): string
    {
        if ($this->is_anonymous) {
            return 'Anonymous';
        }

        return $this->user?->name ?? $this->guest_name ?? 'Anonymous';
    }

    public function parentCountryCode(): ?string
    {
        return static::countryOf(Campaign::class, $this->campaign_id);
    }

    public function typeLabel(): string
    {
        return match ($this->donation_type) {
            self::TYPE_FITR => 'Zakat al-Fitr',
            self::TYPE_ZAKAT => 'Zakat',
            default => 'Sadaqah',
        };
    }
}
