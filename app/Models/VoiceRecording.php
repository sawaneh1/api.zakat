<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The same sentence in one local language: how it is written and how it sounds. */
class VoiceRecording extends Model
{
    use HasUuids;

    public const DISK = 'local';
    public const FOLDER = 'voice';

    protected $fillable = ['voice_phrase_id', 'language', 'words', 'file', 'is_published', 'updated_by'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean'];
    }

    public function phrase(): BelongsTo
    {
        return $this->belongsTo(VoicePhrase::class, 'voice_phrase_id');
    }

    public function path(): ?string
    {
        return $this->file ? self::FOLDER.'/'.$this->file : null;
    }
}
