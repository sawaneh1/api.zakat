<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ConfirmCollectionSignatureRequest extends FormRequest
{
    /** Field-work authorization is enforced in the controller. */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // A captured signature (data URL) or a typed name / PIN acknowledgement.
        return [
            'signature' => ['required', 'string', 'max:200000'],
        ];
    }
}
