<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveVoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isSuperAdmin() ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'words' => ['present', 'nullable', 'string', 'max:1000'],
            // The admin page turns every recording into MP3, which all phones can play.
            'audio' => ['nullable', 'file', 'max:2048', 'mimetypes:audio/mpeg'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'audio.max' => 'The recording is too long. Please keep it under 2 minutes.',
            'audio.mimetypes' => 'The recording must be an MP3 file.',
        ];
    }
}
