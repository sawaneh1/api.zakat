<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCountry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NisabRate extends Model
{
    use BelongsToCountry, HasFactory, HasUuids;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUPERSEDED = 'superseded';
    public const STATUS_PENDING_REVIEW = 'pending_review';

    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_AUTO_FETCHED = 'auto_fetched';

    protected $fillable = [
        'currency',
        'gold_price_per_gram',
        'silver_price_per_gram',
        'nisab_gold_grams',
        'nisab_silver_grams',
        'nisab_threshold_amount',
        'zakat_rate_percent',
        'source',
        'status',
        'effective_from',
        'effective_to',
        'set_by',
    ];

    protected function casts(): array
    {
        return [
            'gold_price_per_gram' => 'decimal:4',
            'silver_price_per_gram' => 'decimal:4',
            'nisab_gold_grams' => 'decimal:4',
            'nisab_silver_grams' => 'decimal:4',
            'nisab_threshold_amount' => 'decimal:2',
            'zakat_rate_percent' => 'decimal:2',
            'effective_from' => 'datetime',
            'effective_to' => 'datetime',
        ];
    }

    public function setter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'set_by');
    }

    public function calculations(): HasMany
    {
        return $this->hasMany(ZakatCalculation::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopePendingReview(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING_REVIEW);
    }

    public function scopeForCurrency(Builder $query, string $currency): Builder
    {
        return $query->where('currency', $currency);
    }
}
