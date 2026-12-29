<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step in the review history of a help request. Never edited. */
class CampaignCheck extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const METHODS = ['documents', 'phone', 'visit'];

    protected $fillable = ['campaign_id', 'user_id', 'outcome', 'method', 'notes'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
