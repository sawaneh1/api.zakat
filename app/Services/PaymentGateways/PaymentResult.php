<?php

namespace App\Services\PaymentGateways;

use App\Models\Donation;

/**
 * Immutable result returned by every payment gateway. `status` maps directly to
 * a Donation status value (completed / failed / pending) so DonationService can
 * apply it without knowing which provider produced it.
 *
 * A pending result carries the provider's hosted-checkout URL in
 * `redirectUrl`; the client sends the donor there to pay.
 */
readonly class PaymentResult
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public bool $successful,
        public string $status,
        public ?string $reference = null,
        public array $meta = [],
        public ?string $redirectUrl = null,
    ) {
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function completed(string $reference, array $meta = []): self
    {
        return new self(true, Donation::STATUS_COMPLETED, $reference, $meta);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function failed(?string $reference = null, array $meta = []): self
    {
        return new self(false, Donation::STATUS_FAILED, $reference, $meta);
    }

    /**
     * The charge was created but the donor has not paid yet.
     *
     * @param  array<string, mixed>  $meta
     */
    public static function pending(string $reference, ?string $redirectUrl = null, array $meta = []): self
    {
        return new self(false, Donation::STATUS_PENDING, $reference, $meta, $redirectUrl);
    }

    public function isPending(): bool
    {
        return $this->status === Donation::STATUS_PENDING;
    }
}
