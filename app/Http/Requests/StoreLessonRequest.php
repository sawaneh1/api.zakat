<?php

namespace App\Http\Requests;

use App\Models\Lesson;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLessonRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'alpha_dash'],
            'category' => ['nullable', Rule::in([
                Lesson::CATEGORY_BASICS, Lesson::CATEGORY_NISAB, Lesson::CATEGORY_CALCULATION,
                Lesson::CATEGORY_LIVESTOCK, Lesson::CATEGORY_AGRICULTURE, Lesson::CATEGORY_RECIPIENTS,
                Lesson::CATEGORY_GENERAL, Lesson::CATEGORY_OTHER,
            ])],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'body' => ['required', 'string'],
            'notes' => ['nullable', 'string'],
            'is_published' => ['nullable', 'boolean'],
            'position' => ['nullable', 'integer', 'min:0'],

            // Inline Q&A entries.
            'faqs' => ['nullable', 'array'],
            'faqs.*.question' => ['required_with:faqs', 'string', 'max:500'],
            'faqs.*.answer' => ['required_with:faqs', 'string'],
            'faqs.*.is_published' => ['nullable', 'boolean'],
            'faqs.*.position' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
