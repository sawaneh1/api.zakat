<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('campaign')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Status is controlled by the admin approval flow, never edited here.
        return [
            'title' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'string'],
            'category' => ['sometimes', Rule::in([
                'medical', 'education', 'housing', 'general', 'infrastructure', 'other',
            ])],
            'cover_image_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'goal_amount' => ['sometimes', 'numeric', 'min:1'],
            'is_urgent' => ['sometimes', 'boolean'],
            'accepts_zakat' => ['sometimes', 'boolean'],
        ];
    }
}
