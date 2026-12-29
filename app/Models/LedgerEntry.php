<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCountry;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only. Never update or delete a row — post a reversing entry instead. */
class LedgerEntry extends Model
{
    use BelongsToCountry, HasUuids;

    public const TYPE_DONATION = 'donation';
    public const TYPE_REFUND = 'refund';
    public const TYPE_PAYOUT = 'payout';
    public const TYPE_PAYOUT_REVERSAL = 'payout_reversal';

    protected $fillable = [
        'payee_type', 'payee_id', 'type', 'amount', 'currency', 'donation_id', 'payout_id', 'description',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function donation(): BelongsTo
    {
        return $this->belongsTo(Donation::class);
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(Payout::class);
    }

    public function parentCountryCode(): ?string
    {
        return $this->donation_id
            ? static::countryOf(Donation::class, $this->donation_id)
            : static::countryOf(Payout::class, $this->payout_id);
    }
}
