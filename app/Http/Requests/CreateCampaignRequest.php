<?php

namespace App\Http\Requests;

use App\Models\Campaign;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Campaign::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in([Campaign::TYPE_MOSQUE, Campaign::TYPE_INDIVIDUAL])],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'category' => ['required', Rule::in([
                'medical', 'education', 'housing', 'general', 'infrastructure', 'other',
            ])],
            'cover_image_url' => ['nullable', 'url', 'max:2048'],
            'goal_amount' => ['required', 'numeric', 'min:1'],
            'is_urgent' => ['nullable', 'boolean'],
            'accepts_zakat' => ['nullable', 'boolean'],
            // Required only for mosque campaigns; must be an existing mosque.
            'mosque_id' => [
                Rule::requiredIf(fn () => $this->input('type') === Campaign::TYPE_MOSQUE),
                'nullable', 'uuid', 'exists:mosques,id',
            ],
        ];
    }
}
