<?php

namespace App\Http\Requests;

use App\Models\PayoutAccount;
use App\Services\Payouts\Payee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePayoutAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // ownership of the payee is enforced in PayoutAccountService
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'payee_type' => ['required', Rule::in(Payee::TYPES)],
            'payee_id' => ['required', 'uuid'],
            'method' => ['required', Rule::in(PayoutAccount::METHODS)],
            'account_name' => ['required', 'string', 'max:255'],
            'phone' => ['required_unless:method,bank', 'nullable', 'string', 'regex:/^\+?[0-9 ]{7,16}$/'],
            'bank_name' => ['required_if:method,bank', 'nullable', 'string', 'max:255'],
            'account_number' => ['required_if:method,bank', 'nullable', 'string', 'max:64'],
            'is_default' => ['nullable', 'boolean'],
        ];
    }
}
