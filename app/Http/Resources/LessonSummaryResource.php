<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Lightweight lesson shape for list screens (no body/notes).
 *
 * @mixin \App\Models\Lesson
 */
class LessonSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'category' => $this->category,
            'excerpt' => $this->excerpt,
            'is_published' => $this->is_published,
            'position' => $this->position,
            'published_at' => $this->published_at,
        ];
    }
}
