<?php

namespace App\Services;

use App\Models\CashPayment;
use App\Models\Donation;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Records a cash donation taken in person (at an office, by a collector, or on a
 * home visit). It reuses DonationService so the money flows through the exact same
 * business rules and completion logic as online giving — cash simply completes
 * immediately via the CashGateway and appears in reports under payment_method=cash.
 */
class CashPaymentService
{
    public function __construct(
        private readonly DonationService $donations,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function record(array $data, User $staff): CashPayment
    {
        /** @var Organization $org */
        $org = Organization::query()->findOrFail($data['organization_id']);

        // Money with no named person or mosque stays with the organization that took
        // it, never with the main one. (Zakat to the general fund is still refused.)
        $keepsIt = $data['recipient_type'] === Donation::RECIPIENT_COUNCIL
            || ($data['recipient_type'] === Donation::RECIPIENT_GENERAL_FUND && $data['donation_type'] === Donation::TYPE_SADAQAH);
        if ($keepsIt) {
            $data['recipient_type'] = Donation::RECIPIENT_ORGANIZATION;
        }

        return DB::transaction(function () use ($data, $staff, $org) {
            // The payer is a walk-in guest by default; the staff member is only
            // the recorder, never the donor.
            $donation = $this->donations->initiate([
                'donation_type' => $data['donation_type'],
                'fitr_people' => $data['fitr_people'] ?? null,
                'recipient_type' => $data['recipient_type'],
                'campaign_id' => $data['campaign_id'] ?? null,
                'organization_id' => $org->id,
                'amount' => $data['amount'],
                'currency' => $data['currency'] ?? null,
                'country_code' => $org->country_code,
                'payment_method' => 'cash',
                'is_anonymous' => $data['is_anonymous'] ?? false,
                'guest_name' => $data['guest_name'] ?? null,
            ], null);

            $cash = CashPayment::create([
                'donation_id' => $donation->id,
                'organization_id' => $org->id,
                'received_by' => $staff->id,
                'receipt_number' => $data['receipt_number'] ?? $this->uniqueReceipt(),
                'amount' => $donation->amount,
                'currency' => $donation->currency,
                'payment_location' => $data['payment_location'] ?? null,
                'notes' => $data['notes'] ?? null,
                'received_at' => $data['received_at'] ?? now(),
            ]);

            $this->audit->log('cash_payment.recorded', $cash, actor: $staff, organizationId: $org->id);

            return $cash->load('donation');
        });
    }

    private function uniqueReceipt(): string
    {
        do {
            $receipt = 'RCP-'.strtoupper(Str::random(8));
        } while (CashPayment::acrossCountries()->where('receipt_number', $receipt)->exists());

        return $receipt;
    }
}
