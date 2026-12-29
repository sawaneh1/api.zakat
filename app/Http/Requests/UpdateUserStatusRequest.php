<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class UpdateUserStatusRequest extends FormRequest
{
    /** Guarded by the admin route middleware; only super admins reach here. */
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', 'in:'.implode(',', [
                User::ROLE_DONOR,
                User::ROLE_MOSQUE_ADMIN,
                User::ROLE_INDIVIDUAL_SEEKER,
                // Only the platform owner can appoint admins.
                ...($this->user()->isSuperAdmin() ? [User::ROLE_COUNTRY_ADMIN, User::ROLE_SUPER_ADMIN] : []),
            ])],
        ];
    }
}
