<?php

namespace App\Http\Requests;

use App\Models\Mosque;
use Illuminate\Foundation\Http\FormRequest;

class RegisterMosqueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Mosque::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'location' => ['required', 'string', 'max:255'],
            'registration_doc_url' => ['nullable', 'url', 'max:2048'],
        ];
    }
}
