<?php

namespace App\Http\Requests;

use App\Models\CampaignDocument;
use App\Support\VoiceNote;
use Illuminate\Validation\Rule;

/** The owner's message: words, their voice, a paper, or all of them. */
class ReplyToReviewRequest extends UploadCampaignDocumentRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['nullable', 'required_without_all:file,voice', 'string', 'max:1000'],
            'type' => ['nullable', Rule::in(CampaignDocument::TYPES)],
            'reply_to_id' => ['nullable', 'uuid'],
            // Same limits as any other paper, but here it is optional.
            'file' => ['nullable', ...array_values(array_diff(parent::rules()['file'], ['required']))],
        ] + VoiceNote::rules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return parent::messages() + VoiceNote::messages() + ['body.required_without_all' => 'Write or say a message, or add a file.'];
    }

    /** @return array{file: \Illuminate\Http\UploadedFile, seconds: int}|null */
    public function voice(): ?array
    {
        return $this->file('voice') ? ['file' => $this->file('voice'), 'seconds' => $this->integer('voice_seconds')] : null;
    }
}
