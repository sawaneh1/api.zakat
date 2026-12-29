<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCountry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Organization extends Model
{
    use BelongsToCountry, HasFactory, HasUuids;

    public const STATUS_PENDING = 'pending';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'name', 'slug', 'description', 'logo_url', 'email', 'phone', 'website',
        'address', 'latitude', 'longitude', 'office_hours', 'services', 'areas_served',
        'is_default_recipient', 'accepts_in_kind', 'status', 'verified_at', 'verified_by',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'office_hours' => 'array',
            'services' => 'array',
            'areas_served' => 'array',
            'is_default_recipient' => 'boolean',
            'accepts_in_kind' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    public function centers(): HasMany
    {
        return $this->hasMany(CollectionCenter::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }
}
