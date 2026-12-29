<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCountry;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ZakatCalculation extends Model
{
    use BelongsToCountry, HasFactory, HasUuids;

    // This table only carries created_at (no updated_at).
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'guest_name',
        'nisab_rate_id',
        'cash_amount',
        'gold_grams',
        'silver_grams',
        'investments_amount',
        'business_assets_amount',
        'receivables_amount',
        'debts_amount',
        'total_zakatable_amount',
        'zakat_due_amount',
        'total_due_amount',
        'meets_nisab',
        'hawl_complete',
    ];

    protected function casts(): array
    {
        return [
            'cash_amount' => 'decimal:2',
            'gold_grams' => 'decimal:4',
            'silver_grams' => 'decimal:4',
            'investments_amount' => 'decimal:2',
            'business_assets_amount' => 'decimal:2',
            'receivables_amount' => 'decimal:2',
            'debts_amount' => 'decimal:2',
            'total_zakatable_amount' => 'decimal:2',
            'zakat_due_amount' => 'decimal:2',
            'total_due_amount' => 'decimal:2',
            'meets_nisab' => 'boolean',
            'hawl_complete' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function nisabRate(): BelongsTo
    {
        return $this->belongsTo(NisabRate::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ZakatCalculationItem::class);
    }

    public function parentCountryCode(): ?string
    {
        return static::countryOf(NisabRate::class, $this->nisab_rate_id);
    }
}
