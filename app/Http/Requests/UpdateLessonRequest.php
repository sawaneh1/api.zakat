<?php

namespace App\Http\Requests;

use App\Models\Lesson;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLessonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage', Lesson::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'string', 'max:255'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:255', 'alpha_dash'],
            'category' => ['sometimes', Rule::in([
                Lesson::CATEGORY_BASICS, Lesson::CATEGORY_NISAB, Lesson::CATEGORY_CALCULATION,
                Lesson::CATEGORY_LIVESTOCK, Lesson::CATEGORY_AGRICULTURE, Lesson::CATEGORY_RECIPIENTS,
                Lesson::CATEGORY_GENERAL, Lesson::CATEGORY_OTHER,
            ])],
            'excerpt' => ['sometimes', 'nullable', 'string', 'max:500'],
            'body' => ['sometimes', 'string'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'is_published' => ['sometimes', 'boolean'],
            'position' => ['sometimes', 'integer', 'min:0'],

            // Passing faqs replaces the lesson's FAQ set.
            'faqs' => ['sometimes', 'array'],
            'faqs.*.question' => ['required_with:faqs', 'string', 'max:500'],
            'faqs.*.answer' => ['required_with:faqs', 'string'],
            'faqs.*.is_published' => ['nullable', 'boolean'],
            'faqs.*.position' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
