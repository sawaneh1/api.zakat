<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lesson extends Model
{
    use HasFactory, HasUuids;

    public const CATEGORY_BASICS = 'basics';
    public const CATEGORY_NISAB = 'nisab';
    public const CATEGORY_CALCULATION = 'calculation';
    public const CATEGORY_LIVESTOCK = 'livestock';
    public const CATEGORY_AGRICULTURE = 'agriculture';
    public const CATEGORY_RECIPIENTS = 'recipients';
    public const CATEGORY_GENERAL = 'general';
    public const CATEGORY_OTHER = 'other';

    protected $fillable = [
        'title',
        'slug',
        'category',
        'excerpt',
        'body',
        'notes',
        'is_published',
        'position',
        'published_at',
        'author_id',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'published_at' => 'datetime',
            'position' => 'integer',
        ];
    }

    public function faqs(): HasMany
    {
        return $this->hasMany(LessonFaq::class)->orderBy('position');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('position')->orderByDesc('published_at');
    }
}
