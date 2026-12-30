<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // A user may sign up with email, phone, or both — but at least one.
            'email' => ['nullable', 'required_without:phone', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'required_without:email', 'string', PhoneNumber::RULE],
            'password' => ['required', 'confirmed', Password::defaults()],
            // super_admin can NEVER be self-assigned via public registration.
            'role' => ['nullable', 'in:'.implode(',', [
                User::ROLE_DONOR,
                User::ROLE_MOSQUE_ADMIN,
                User::ROLE_INDIVIDUAL_SEEKER,
            ])],
        ];
    }
}
