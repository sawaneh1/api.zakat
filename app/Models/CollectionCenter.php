<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCountry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CollectionCenter extends Model
{
    use BelongsToCountry, HasFactory, HasUuids;

    protected $fillable = [
        'organization_id', 'name', 'address', 'latitude', 'longitude',
        'phone', 'office_hours', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'office_hours' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function parentCountryCode(): ?string
    {
        return static::countryOf(Organization::class, $this->organization_id);
    }
}
