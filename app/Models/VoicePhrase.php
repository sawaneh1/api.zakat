<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One English sentence the app says, or a word people can look up. */
class VoicePhrase extends Model
{
    use HasUuids;

    public const PAGE_WORDS = 'words';

    /** Buttons and other small words: people see them, so writing is enough. */
    public const PAGE_LABELS = 'labels';

    protected $fillable = ['english', 'page', 'emoji', 'position', 'is_custom', 'is_active'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'is_custom' => 'boolean', 'is_active' => 'boolean'];
    }

    public function recordings(): HasMany
    {
        return $this->hasMany(VoiceRecording::class);
    }
}
