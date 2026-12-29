<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('organization')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Status is controlled by admin moderation, never edited here.
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:255', 'alpha_dash'],
            'description' => ['sometimes', 'nullable', 'string'],
            'logo_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'website' => ['sometimes', 'nullable', 'url', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'office_hours' => ['sometimes', 'nullable', 'array'],
            'services' => ['sometimes', 'nullable', 'array'],
            'services.*' => ['string', 'max:100'],
            'areas_served' => ['sometimes', 'nullable', 'array'],
            'areas_served.*' => ['string', 'max:100'],
            'accepts_in_kind' => ['sometimes', 'boolean'],
        ];
    }
}
