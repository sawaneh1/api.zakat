<?php

namespace App\Http\Requests;

use App\Services\Payouts\Payee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RequestPayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // ownership of the payee is enforced in PayoutService
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'payee_type' => ['required', Rule::in(Payee::TYPES)],
            'payee_id' => ['required', 'uuid'],
            'amount' => ['required', 'numeric', 'min:0.01', 'decimal:0,2'],
            'payout_account_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
