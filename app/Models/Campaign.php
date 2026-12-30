<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCountry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Campaign extends Model
{
    use BelongsToCountry, HasFactory, HasUuids;

    public const TYPE_MOSQUE = 'mosque';
    public const TYPE_INDIVIDUAL = 'individual';

    public const STATUS_PENDING = 'pending';
    /** Sent back to the owner for more information. */
    public const STATUS_NEEDS_INFO = 'needs_info';
    /** Checked by one admin; waiting for a different admin to approve. */
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CLOSED = 'closed';

    /** Anyone may open these; every other status is private. */
    public const PUBLIC_STATUSES = [self::STATUS_ACTIVE, self::STATUS_COMPLETED, self::STATUS_CLOSED];

    /** The eight groups who may receive Zakat (Qur'an 9:60). */
    public const ZAKAT_CATEGORIES = [
        'poor', 'needy', 'administrators', 'new_muslims', 'captives', 'debtors', 'cause_of_allah', 'travellers',
    ];

    protected $fillable = [
        'type',
        'owner_id',
        'mosque_id',
        'title',
        'description',
        'category',
        'cover_image_url',
        'goal_amount',
        'raised_amount',
        'is_urgent',
        'status',
        'accepts_zakat',
        'verified_by',
        'checked_by',
        'checked_at',
        'zakat_category',
        'review_note',
    ];

    protected function casts(): array
    {
        return [
            'goal_amount' => 'decimal:2',
            'raised_amount' => 'decimal:2',
            'is_urgent' => 'boolean',
            'accepts_zakat' => 'boolean',
            'checked_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function mosque(): BelongsTo
    {
        return $this->belongsTo(Mosque::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CampaignDocument::class)->orderBy('created_at');
    }

    public function checks(): HasMany
    {
        return $this->hasMany(CampaignCheck::class)->latest('created_at');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(CampaignMessage::class)->orderBy('created_at')->orderBy('id');
    }

    public function isPublic(): bool
    {
        return in_array($this->status, self::PUBLIC_STATUSES, true);
    }

    /** Once checked, the story, goal and proof are locked so nothing changes afterwards. */
    public function isEditableByOwner(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_NEEDS_INFO], true);
    }

    /** The reviewers and the owner can talk until there is a final decision. */
    public function isUnderReview(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_NEEDS_INFO, self::STATUS_VERIFIED], true);
    }

    public function donations(): HasMany
    {
        return $this->hasMany(Donation::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeAcceptsZakat(Builder $query): Builder
    {
        return $query->where('accepts_zakat', true);
    }

    public function parentCountryCode(): ?string
    {
        return $this->mosque_id ? static::countryOf(Mosque::class, $this->mosque_id) : User::query()->whereKey($this->owner_id)->value('country_code');
    }
}
