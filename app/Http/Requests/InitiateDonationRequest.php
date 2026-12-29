<?php

namespace App\Http\Requests;

use App\Support\CurrentCountry;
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
            'donation_type' => ['required', Rule::in(Donation::TYPES)],
            'fitr_people' => ['nullable', 'required_if:donation_type,'.Donation::TYPE_FITR, 'integer', 'min:1', 'max:1000'],
            'recipient_type' => ['required', Rule::in([
                Donation::RECIPIENT_COUNCIL,
                Donation::RECIPIENT_SEEKER,
                Donation::RECIPIENT_MOSQUE_CAMPAIGN,
                Donation::RECIPIENT_SPLIT,
                Donation::RECIPIENT_GENERAL_FUND,
                Donation::RECIPIENT_ORGANIZATION,
            ])],
            'organization_id' => [
                Rule::requiredIf(fn () => $this->input('recipient_type') === Donation::RECIPIENT_ORGANIZATION),
                'nullable', 'uuid',
            ],
            'campaign_id' => [
                Rule::requiredIf(fn () => in_array($this->input('recipient_type'), $campaignRecipients, true)),
                'nullable', 'uuid', 'exists:campaigns,id',
            ],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'currency' => ['nullable', 'string', 'size:3'],
            'payment_method' => ['required', Rule::in($this->availablePaymentMethods())],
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

    /**
     * Fake mode accepts every method; live mode only those a real provider
     * (Jokoor Pay) actually processes.
     *
     * @return array<int, string>
     */
    private function availablePaymentMethods(): array
    {
        $all = app(CurrentCountry::class)->country()->onlinePaymentMethods();

        if (config('zakat.payment_driver') === 'jokoor') {
            return array_values(array_intersect($all, (array) config('zakat.jokoor_methods', [])));
        }

        return $all;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('currency')) {
            $this->merge(['currency' => strtoupper((string) $this->input('currency'))]);
        }
    }
}
