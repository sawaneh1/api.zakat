<?php

namespace App\Http\Requests;

use App\Models\CampaignDocument;
use Illuminate\Validation\Rule;

/** The owner's message: words, a paper, or both. */
class ReplyToReviewRequest extends UploadCampaignDocumentRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['nullable', 'required_without:file', 'string', 'max:1000'],
            'type' => ['nullable', Rule::in(CampaignDocument::TYPES)],
            'reply_to_id' => ['nullable', 'uuid'],
            // Same limits as any other paper, but here it is optional.
            'file' => ['nullable', ...array_values(array_diff(parent::rules()['file'], ['required']))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return parent::messages() + ['body.required_without' => 'Write a message or add a file.'];
    }
}
