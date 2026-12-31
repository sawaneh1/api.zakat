<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One message between the reviewers and the owner of a help request. */
class CampaignMessage extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [
        'campaign_id', 'user_id', 'from_admin', 'body', 'document_type', 'document_id',
        'needs_answer', 'answered_at', 'reply_to_id', 'read_at',
        'voice_path', 'voice_mime', 'voice_seconds',
    ];

    protected $hidden = ['voice_path'];

    protected function casts(): array
    {
        return [
            'from_admin' => 'boolean',
            'needs_answer' => 'boolean',
            'voice_seconds' => 'integer',
            'answered_at' => 'datetime',
            'read_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(CampaignDocument::class);
    }

    public function scopeOpenQuestions(Builder $query): Builder
    {
        return $query->where('needs_answer', true)->whereNull('answered_at');
    }

    public function scopeUnreadFrom(Builder $query, bool $admin): Builder
    {
        return $query->where('from_admin', $admin)->whereNull('read_at');
    }
}
