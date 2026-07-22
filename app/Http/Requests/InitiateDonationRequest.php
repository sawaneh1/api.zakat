<?php

namespace App\Http\Requests;

use App\Models\Donation;
use App\Models\DonationSplit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InitiateDonationRequest extends FormRequest
{
    /** No auth required — guests can donate. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $campaignRecipients = [Donation::RECIPIENT_SEEKER, Donation::RECIPIENT_MOSQUE_CAMPAIGN];

        return [
            'donation_type' => ['required', Rule::in([Donation::TYPE_ZAKAT, Donation::TYPE_SADAQAH])],
            'recipient_type' => ['required', Rule::in([
                Donation::RECIPIENT_COUNCIL,
                Donation::RECIPIENT_SEEKER,
                Donation::RECIPIENT_MOSQUE_CAMPAIGN,
                Donation::RECIPIENT_SPLIT,
                Donation::RECIPIENT_GENERAL_FUND,
            ])],
            'campaign_id' => [
                Rule::requiredIf(fn () => in_array($this->input('recipient_type'), $campaignRecipients, true)),
                'nullable', 'uuid', 'exists:campaigns,id',
            ],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'currency' => ['nullable', 'string', 'size:3'],
            'payment_method' => ['required', Rule::in([
                'qmoney', 'wave', 'afromoney', 'yoona', 'nafa_wallet', 'card', 'bank_transfer',
            ])],
            'is_anonymous' => ['nullable', 'boolean'],
            'guest_name' => ['nullable', 'string', 'max:255'],
            'is_recurring' => ['nullable', 'boolean'],
            // Only meaningful for zakat donations.
            'zakat_calculation_id' => ['nullable', 'uuid', 'exists:zakat_calculations,id'],
            // Split allocations.
            'splits' => [
                Rule::requiredIf(fn () => $this->input('recipient_type') === Donation::RECIPIENT_SPLIT),
                'array', 'min:1',
            ],
            'splits.*.target_type' => ['required_with:splits', Rule::in([
                DonationSplit::TARGET_COUNCIL,
                DonationSplit::TARGET_SEEKER,
                DonationSplit::TARGET_MOSQUE_CAMPAIGN,
                DonationSplit::TARGET_GENERAL_FUND,
            ])],
            'splits.*.target_id' => ['nullable', 'uuid'],
            'splits.*.amount' => ['required_with:splits', 'numeric', 'min:0.01'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('currency')) {
            $this->merge(['currency' => strtoupper((string) $this->input('currency'))]);
        }
    }
}
