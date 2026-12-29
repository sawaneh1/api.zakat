<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCountry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Institution extends Model
{
    use BelongsToCountry, HasFactory, HasUuids;

    protected $fillable = [
        'name',
        'description',
        'logo_url',
        'is_default_zakat_recipient',
    ];

    protected function casts(): array
    {
        return [
            'is_default_zakat_recipient' => 'boolean',
        ];
    }

    public function scopeDefaultZakatRecipient(Builder $query): Builder
    {
        return $query->where('is_default_zakat_recipient', true);
    }
}
