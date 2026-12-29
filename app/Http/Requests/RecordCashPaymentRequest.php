<?php

namespace App\Http\Requests;

use App\Models\Donation;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordCashPaymentRequest extends FormRequest
{
    /** Only an org's own staff (or a super admin) may record cash for that org. */
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }
        if ($user->isAdmin()) {
            return true; // the service only finds organizations in their country
        }

        return ($user->isOrgAdmin() || $user->isCollector())
            && $user->belongsToOrganization((string) $this->input('organization_id'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $campaignRecipients = [Donation::RECIPIENT_SEEKER, Donation::RECIPIENT_MOSQUE_CAMPAIGN];

        return [
            'organization_id' => ['required', 'uuid', 'exists:organizations,id'],
            'donation_type' => ['required', Rule::in(Donation::TYPES)],
            'fitr_people' => ['nullable', 'required_if:donation_type,'.Donation::TYPE_FITR, 'integer', 'min:1', 'max:1000'],
            'recipient_type' => ['required', Rule::in([
                Donation::RECIPIENT_COUNCIL, Donation::RECIPIENT_SEEKER,
                Donation::RECIPIENT_MOSQUE_CAMPAIGN, Donation::RECIPIENT_GENERAL_FUND,
            ])],
            'campaign_id' => [
                Rule::requiredIf(fn () => in_array($this->input('recipient_type'), $campaignRecipients, true)),
                'nullable', 'uuid', 'exists:campaigns,id',
            ],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'currency' => ['nullable', 'string', 'size:3'],
            'is_anonymous' => ['nullable', 'boolean'],
            'guest_name' => ['nullable', 'string', 'max:255'],
            'receipt_number' => ['nullable', 'string', 'max:100', 'unique:cash_payments,receipt_number'],
            'payment_location' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'received_at' => ['nullable', 'date'],
        ];
    }
}
