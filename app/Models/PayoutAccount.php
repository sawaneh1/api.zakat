<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCountry;
use App\Services\Payouts\Payee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayoutAccount extends Model
{
    use BelongsToCountry, HasUuids;

    public const METHOD_WAVE = 'wave';
    public const METHOD_AFRIMONEY = 'afrimoney';
    public const METHOD_BANK = 'bank';
    public const METHODS = [self::METHOD_WAVE, self::METHOD_AFRIMONEY, self::METHOD_BANK];

    public const STATUS_PENDING = 'pending';
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_DISABLED = 'disabled';

    protected $fillable = [
        'payee_type', 'payee_id', 'method', 'account_name', 'phone', 'bank_name',
        'account_number', 'status', 'is_default', 'rejection_reason', 'created_by',
        'verified_by', 'verified_at', 'provider_recipient_id',
    ];

    protected $hidden = ['account_number'];

    protected function casts(): array
    {
        return [
            'account_number' => 'encrypted',
            'is_default' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    public function payee(): Payee
    {
        return new Payee($this->payee_type, $this->payee_id);
    }

    public function isWallet(): bool
    {
        return $this->method !== self::METHOD_BANK;
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function scopeForPayee(Builder $query, Payee $payee): Builder
    {
        return $query->where('payee_type', $payee->type)->where('payee_id', $payee->id);
    }

    /** "+220•••4321" / "•••• 6789" — never show full numbers in lists. */
    public function maskedDestination(): string
    {
        if ($this->isWallet()) {
            $phone = (string) $this->phone;

            return substr($phone, 0, 4).'•••'.substr($phone, -4);
        }

        return trim(($this->bank_name ?? '').' •••• '.substr((string) $this->account_number, -4));
    }

    public function parentCountryCode(): ?string
    {
        return $this->payee()->countryCode();
    }
}
