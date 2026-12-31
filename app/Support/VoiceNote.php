<?php

namespace App\Support;

/** The rules for a spoken message, the same for both sides of the conversation. */
final class VoiceNote
{
    public const MAX_SECONDS = 180;

    /**
     * Only kinds that every phone and browser can play: the app records M4A, and the
     * website and admin turn theirs into MP3. Checked against the real content, where
     * an M4A from Android looks like "video/mp4".
     */
    public const FILE_RULES = ['file', 'max:4096', 'mimetypes:audio/mpeg,audio/mp4,audio/x-m4a,video/mp4'];

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'voice' => ['nullable', ...self::FILE_RULES],
            // Only shown next to the play button. A little room for the last second.
            'voice_seconds' => ['nullable', 'required_with:voice', 'integer', 'min:1', 'max:'.(self::MAX_SECONDS + 5)],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'voice.max' => 'The voice message is too long. Please keep it under 3 minutes.',
            'voice.mimetypes' => 'This voice message could not be opened. Please record it again.',
        ];
    }
}
