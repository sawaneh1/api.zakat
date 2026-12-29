<?php

namespace App\Http\Requests;

use App\Models\CollectionRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateCollectionRequestRequest extends FormRequest
{
    /** Guests may request in-kind collection. */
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
            'organization_id' => ['required', 'uuid', 'exists:organizations,id'],
            'method' => ['required', Rule::in([CollectionRequest::METHOD_PICKUP, CollectionRequest::METHOD_SELF_DELIVERY])],

            // Self-delivery needs a center; pickup needs a location.
            'collection_center_id' => [
                Rule::requiredIf(fn () => $this->input('method') === CollectionRequest::METHOD_SELF_DELIVERY),
                'nullable', 'uuid', 'exists:collection_centers,id',
            ],
            'address' => [
                Rule::requiredIf(fn () => $this->input('method') === CollectionRequest::METHOD_PICKUP
                    && ! $this->filled('latitude')),
                'nullable', 'string', 'max:500',
            ],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'location_notes' => ['nullable', 'string', 'max:500'],

            'contact_phone' => ['required', 'string', 'max:50'],
            'contact_alt' => ['nullable', 'string', 'max:50'],
            'guest_name' => ['nullable', 'string', 'max:255'],
            'zakat_calculation_id' => ['nullable', 'uuid', 'exists:zakat_calculations,id'],

            'preferred_date' => ['nullable', 'date', 'after_or_equal:today'],
            'preferred_time_slot' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:2000'],

            // What is being given.
            'goods' => ['required', 'array', 'min:1'],
            'goods.*.category' => ['required', 'string', 'max:100'],
            'goods.*.description' => ['nullable', 'string', 'max:255'],
            'goods.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'goods.*.unit' => ['nullable', 'string', 'max:50'],
            'goods.*.estimated_value' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
