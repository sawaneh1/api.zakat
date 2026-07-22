<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DonationSplit extends Model
{
    use HasFactory, HasUuids;

    public const TARGET_COUNCIL = 'council';
    public const TARGET_SEEKER = 'seeker';
    public const TARGET_MOSQUE_CAMPAIGN = 'mosque_campaign';
    public const TARGET_GENERAL_FUND = 'general_fund';

    protected $fillable = [
        'donation_id',
        'target_type',
        'target_id',
        'amount',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }

    public function donation(): BelongsTo
    {
        return $this->belongsTo(Donation::class);
    }
}
