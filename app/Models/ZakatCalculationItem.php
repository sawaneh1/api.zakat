<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ZakatCalculationItem extends Model
{
    use HasFactory, HasUuids;

    public const UPDATED_AT = null;

    public const CATEGORY_AGRICULTURE = 'agriculture';
    public const CATEGORY_LIVESTOCK_CAMEL = 'livestock_camel';
    public const CATEGORY_LIVESTOCK_CATTLE = 'livestock_cattle';
    public const CATEGORY_LIVESTOCK_SHEEP = 'livestock_sheep';
    public const CATEGORY_TREASURE = 'treasure';
    public const CATEGORY_FITR = 'fitr';

    protected $fillable = [
        'category',
        'label',
        'inputs',
        'meets_nisab',
        'rate_percent',
        'zakatable_amount',
        'due_amount',
        'animals_due',
        'due_in_kind',
        'cash_equivalent',
    ];

    protected function casts(): array
    {
        return [
            'inputs' => 'array',
            'meets_nisab' => 'boolean',
            'rate_percent' => 'decimal:2',
            'zakatable_amount' => 'decimal:2',
            'due_amount' => 'decimal:2',
            'animals_due' => 'integer',
            'cash_equivalent' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    public function calculation(): BelongsTo
    {
        return $this->belongsTo(ZakatCalculation::class, 'zakat_calculation_id');
    }
}
