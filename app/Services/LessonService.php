<?php

namespace App\Services;

use App\Models\Lesson;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Create/update logic for admin-authored Zakat lessons and their FAQ entries.
 * FAQs are managed inline with the lesson: passing a `faqs` array replaces the
 * lesson's FAQ set (a simple, predictable CMS behaviour).
 */
class LessonService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $author = null): Lesson
    {
        return DB::transaction(function () use ($data, $author) {
            $published = (bool) ($data['is_published'] ?? false);

            $lesson = Lesson::create([
                'title' => $data['title'],
                'slug' => $this->uniqueSlug($data['slug'] ?? $data['title']),
                'category' => $data['category'] ?? Lesson::CATEGORY_GENERAL,
                'excerpt' => $data['excerpt'] ?? null,
                'body' => $data['body'],
                'notes' => $data['notes'] ?? null,
                'is_published' => $published,
                'position' => $data['position'] ?? 0,
                'published_at' => $published ? now() : null,
                'author_id' => $author?->id,
            ]);

            if (array_key_exists('faqs', $data)) {
                $this->syncFaqs($lesson, $data['faqs'] ?? []);
            }

            return $lesson->load('faqs');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Lesson $lesson, array $data): Lesson
    {
        return DB::transaction(function () use ($lesson, $data) {
            $attributes = array_intersect_key($data, array_flip([
                'title', 'category', 'excerpt', 'body', 'notes', 'position',
            ]));

            // Only change the slug when one is explicitly supplied (keeps links stable).
            if (! empty($data['slug'])) {
                $attributes['slug'] = $this->uniqueSlug($data['slug'], $lesson->id);
            }

            // Stamp published_at the first time a lesson becomes published.
            if (array_key_exists('is_published', $data)) {
                $attributes['is_published'] = (bool) $data['is_published'];
                if ($attributes['is_published'] && ! $lesson->published_at) {
                    $attributes['published_at'] = now();
                }
            }

            $lesson->update($attributes);

            if (array_key_exists('faqs', $data)) {
                $this->syncFaqs($lesson, $data['faqs'] ?? []);
            }

            return $lesson->load('faqs');
        });
    }

    public function delete(Lesson $lesson): void
    {
        $lesson->delete(); // faqs cascade
    }

    /**
     * Replace the lesson's FAQ set with the supplied entries, preserving order.
     *
     * @param  array<int, array<string, mixed>>  $faqs
     */
    private function syncFaqs(Lesson $lesson, array $faqs): void
    {
        $lesson->faqs()->delete();

        foreach (array_values($faqs) as $index => $faq) {
            $lesson->faqs()->create([
                'question' => $faq['question'],
                'answer' => $faq['answer'],
                'is_published' => $faq['is_published'] ?? true,
                'position' => $faq['position'] ?? $index,
            ]);
        }
    }

    private function uniqueSlug(string $source, ?string $ignoreId = null): string
    {
        $base = Str::slug($source) ?: 'lesson';
        $slug = $base;
        $suffix = 2;

        while (
            Lesson::query()
                ->where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
                ->exists()
        ) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
