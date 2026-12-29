<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCountry;
use App\Services\Payouts\Payee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payout extends Model
{
    use BelongsToCountry, HasUuids;

    public const STATUS_REQUESTED = 'requested';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_AWAITING_TRANSFER = 'awaiting_transfer';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'payee_type', 'payee_id', 'payout_account_id', 'amount', 'currency', 'status',
        'provider', 'provider_ref', 'notes', 'failure_reason', 'requested_by',
        'approved_by', 'rejected_by', 'approved_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'approved_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function payee(): Payee
    {
        return new Payee($this->payee_type, $this->payee_id);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(PayoutAccount::class, 'payout_account_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function parentCountryCode(): ?string
    {
        return $this->payee()->countryCode();
    }
}
