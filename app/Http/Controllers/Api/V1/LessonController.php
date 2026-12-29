<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\LessonFaqResource;
use App\Http\Resources\LessonResource;
use App\Http\Resources\LessonSummaryResource;
use App\Models\Lesson;
use App\Models\LessonFaq;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Public, read-only access to Zakat educational content for the web and mobile
 * apps. Only published lessons and FAQs are visible here.
 */
class LessonController extends Controller
{
    /** Published lessons, newest/most-ordered first. Optional ?category= filter. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $lessons = Lesson::query()
            ->published()
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->query('category')))
            ->ordered()
            ->paginate(20);

        return LessonSummaryResource::collection($lessons);
    }

    /** A single published lesson (by slug) with its published FAQs. */
    public function show(Lesson $lesson): LessonResource
    {
        abort_unless($lesson->is_published, 404);

        $lesson->load(['faqs' => fn ($q) => $q->published()]);

        return new LessonResource($lesson);
    }

    /**
     * Aggregated published Q&A for a general FAQ screen: standalone FAQs plus the
     * FAQs of published lessons.
     */
    public function faqs(): AnonymousResourceCollection
    {
        $faqs = LessonFaq::query()
            ->published()
            ->where(function ($q) {
                $q->whereNull('lesson_id')
                    ->orWhereHas('lesson', fn ($l) => $l->published());
            })
            ->orderBy('position')
            ->paginate(50);

        return LessonFaqResource::collection($faqs);
    }
}
