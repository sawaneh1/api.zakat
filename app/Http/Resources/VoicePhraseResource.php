<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** For the admin. Expects `recordings` loaded for one language only. */
class VoicePhraseResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $recording = $this->recordings->first();

        return [
            'id' => $this->id,
            'english' => $this->english,
            'page' => $this->page,
            'emoji' => $this->emoji,
            'is_custom' => $this->is_custom,
            'words' => $recording?->words,
            // Changes with every new sound, so the page knows when to load it again.
            'file' => $recording?->file,
            'is_published' => (bool) $recording?->is_published,
        ];
    }
}
