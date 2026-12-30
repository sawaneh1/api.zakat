<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\User;
use App\Models\VoicePhrase;
use App\Models\VoiceRecording;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class VoiceService
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** @return array<string, string> code => name */
    public static function languages(): array
    {
        return array_map(
            fn (array $language) => $language['name'],
            array_filter(config('voice.languages'), fn (array $language) => $language['enabled']),
        );
    }

    /** Whether people say "dalasi 100" and not "100 dalasi". */
    public static function unitFirst(string $language): bool
    {
        return (bool) config("voice.languages.$language.unit_first", false);
    }

    /** Brings the list of sentences up to date with the app. Recordings are never deleted here. */
    public function sync(): int
    {
        $phrases = json_decode(file_get_contents(resource_path('voice/phrases.json')), true, flags: JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($phrases) {
            VoicePhrase::query()->where('is_custom', false)->update(['is_active' => false]);
            foreach ($phrases as $position => $phrase) {
                VoicePhrase::updateOrCreate(['english' => $phrase['english']], [
                    'page' => $phrase['page'],
                    'emoji' => $phrase['emoji'] ?? null,
                    'position' => $position,
                    'is_custom' => false,
                    'is_active' => true,
                ]);
            }
        });

        return count($phrases);
    }

    /** A new sound waits until someone has listened to it and puts it in the app. */
    public function save(VoicePhrase $phrase, string $language, ?string $words, ?UploadedFile $audio, User $admin): VoiceRecording
    {
        $file = $audio ? Str::uuid().'.mp3' : null;
        if ($audio && $audio->storeAs(VoiceRecording::FOLDER, $file, VoiceRecording::DISK) === false) {
            throw new DomainException('The recording could not be saved. Please try again.');
        }

        $old = null;
        $recording = DB::transaction(function () use ($phrase, $language, $words, $file, $admin, &$old) {
            // Locking the sentence keeps two people from saving the first recording at once.
            VoicePhrase::query()->lockForUpdate()->findOrFail($phrase->id);
            $recording = VoiceRecording::firstOrNew(['voice_phrase_id' => $phrase->id, 'language' => $language]);
            $recording->fill(['words' => $words, 'updated_by' => $admin->id]);
            if ($file) {
                $old = $recording->path();
                $recording->fill(['file' => $file, 'is_published' => false]);
            }
            if (! $recording->file && blank($words)) {
                $recording->is_published = false;
            }
            $recording->save();
            $this->audit->log('voice.saved', $recording, new: [
                'english' => $phrase->english, 'language' => $language, 'words' => $words, 'new_sound' => (bool) $file,
            ], actor: $admin);

            return $recording;
        });

        if ($old) {
            Storage::disk(VoiceRecording::DISK)->delete($old);
        }

        return $recording;
    }

    public function publish(VoicePhrase $phrase, string $language, bool $published, User $admin): VoiceRecording
    {
        $recording = $phrase->recordings()->where('language', $language)->first();
        $written = $phrase->page === VoicePhrase::PAGE_LABELS && filled($recording?->words);
        if ($published && ! $recording?->file && ! $written) {
            throw new DomainException('Record this sentence first.');
        }
        abort_unless((bool) $recording, 404);

        $recording->update(['is_published' => $published]);
        $this->audit->log($published ? 'voice.published' : 'voice.unpublished', $recording, new: [
            'english' => $phrase->english, 'language' => $language,
        ], actor: $admin);

        return $recording;
    }

    public function addWord(string $english, ?string $emoji, User $admin): VoicePhrase
    {
        $word = VoicePhrase::create([
            'english' => $english,
            'emoji' => $emoji,
            'page' => VoicePhrase::PAGE_WORDS,
            'position' => 10000,
            'is_custom' => true,
        ]);
        $this->audit->log('voice.word_added', $word, new: ['english' => $english], actor: $admin);

        return $word;
    }

    public function removeWord(VoicePhrase $phrase, User $admin): void
    {
        if (! $phrase->is_custom) {
            throw new DomainException('The app uses this sentence, so it cannot be removed.');
        }

        $files = $phrase->recordings->map->path()->filter()->values()->all();
        DB::transaction(function () use ($phrase, $admin) {
            $this->audit->log('voice.word_removed', $phrase, old: ['english' => $phrase->english], actor: $admin);
            $phrase->delete();
        });
        Storage::disk(VoiceRecording::DISK)->delete($files);
    }
}
