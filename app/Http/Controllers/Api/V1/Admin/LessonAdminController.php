<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLessonRequest;
use App\Http\Requests\UpdateLessonRequest;
use App\Http\Resources\LessonResource;
use App\Http\Resources\LessonSummaryResource;
use App\Models\Lesson;
use App\Services\LessonService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LessonAdminController extends Controller
{
    public function __construct(private readonly LessonService $lessons)
    {
    }

    /** All lessons including drafts. */
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('manage', Lesson::class);

        return LessonSummaryResource::collection(
            Lesson::query()->ordered()->paginate(30)
        );
    }

    public function store(StoreLessonRequest $request): JsonResponse
    {
        $lesson = $this->lessons->create($request->validated(), $request->user());

        return (new LessonResource($lesson))->response()->setStatusCode(201);
    }

    public function show(Lesson $lesson): LessonResource
    {
        $this->authorize('manage', Lesson::class);

        return new LessonResource($lesson->load('faqs'));
    }

    public function update(UpdateLessonRequest $request, Lesson $lesson): LessonResource
    {
        return new LessonResource($this->lessons->update($lesson, $request->validated()));
    }

    public function destroy(Lesson $lesson): JsonResponse
    {
        $this->authorize('manage', Lesson::class);

        $this->lessons->delete($lesson);

        return response()->json(['message' => 'Lesson deleted.']);
    }
}
