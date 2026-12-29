<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCountry;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashPayment extends Model
{
    use BelongsToCountry, HasFactory, HasUuids;

    protected $fillable = [
        'donation_id', 'organization_id', 'received_by', 'receipt_number',
        'amount', 'currency', 'payment_location', 'notes', 'received_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'received_at' => 'datetime',
        ];
    }

    public function donation(): BelongsTo
    {
        return $this->belongsTo(Donation::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function parentCountryCode(): ?string
    {
        return static::countryOf(Organization::class, $this->organization_id);
    }
}
