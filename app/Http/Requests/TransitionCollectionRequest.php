<?php

namespace App\Http\Requests;

use App\Models\CollectionRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransitionCollectionRequest extends FormRequest
{
    /** Authorization is enforced in the controller (manage vs field work). */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in([
                CollectionRequest::STATUS_SCHEDULED,
                CollectionRequest::STATUS_IN_PROGRESS,
                CollectionRequest::STATUS_COLLECTED,
                CollectionRequest::STATUS_RECEIVED,
                CollectionRequest::STATUS_VERIFIED,
                CollectionRequest::STATUS_DISTRIBUTED,
                CollectionRequest::STATUS_CANCELLED,
            ])],

            // scheduled
            'scheduled_at' => [
                Rule::requiredIf(fn () => $this->input('status') === CollectionRequest::STATUS_SCHEDULED),
                'nullable', 'date',
            ],
            'assigned_collector_id' => ['nullable', 'uuid', 'exists:users,id'],

            // collected
            'estimated_weight' => ['nullable', 'numeric', 'min:0'],
            'estimated_value' => ['nullable', 'numeric', 'min:0'],
            'collector_notes' => ['nullable', 'string', 'max:2000'],
            'goods' => ['nullable', 'array'],
            'goods.*.category' => ['required_with:goods', 'string', 'max:100'],
            'goods.*.description' => ['nullable', 'string', 'max:255'],
            'goods.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'goods.*.unit' => ['nullable', 'string', 'max:50'],
            'goods.*.estimated_value' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
