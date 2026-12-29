<?php

namespace App\Http\Requests;

use App\Models\CampaignDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UploadCampaignDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageDocuments', $this->route('campaign')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(CampaignDocument::TYPES)],
            // Checked against the file's real content, not its name.
            'file' => ['required', 'file', 'max:8192', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.max' => 'The file is too big. The limit is 8 MB.',
            'file.mimetypes' => 'Please add a photo (JPG, PNG) or a PDF.',
        ];
    }
}
