<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AddCollectionPhotoRequest extends FormRequest
{
    /** Authorization (field work) is enforced in the controller. */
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
            'url' => ['required', 'url', 'max:2048'],
            'caption' => ['nullable', 'string', 'max:255'],
        ];
    }
}
