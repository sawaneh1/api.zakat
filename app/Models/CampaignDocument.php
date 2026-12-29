<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Private proof for a help request. The file lives on the "local" disk only. */
class CampaignDocument extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const DISK = 'local';

    public const TYPE_IDENTITY = 'identity';
    public const TYPES = [self::TYPE_IDENTITY, 'medical', 'school', 'bill', 'photo', 'letter', 'other'];

    protected $fillable = ['campaign_id', 'type', 'original_name', 'path', 'mime_type', 'size', 'uploaded_by'];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['size' => 'integer', 'created_at' => 'datetime'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
