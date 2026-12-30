<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\VoiceRecording;
use App\Services\VoiceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** What the app plays: only recordings an admin has put live. */
class VoiceController extends Controller
{
    /** Languages with at least one live recording, and the one that says hello in each. */
    public function index(): JsonResponse
    {
        $live = $this->live()->distinct()->pluck('language')->all();
        $hello = $this->live()->whereRelation('phrase', 'page', 'welcome')->pluck('file', 'language');

        return response()->json(['data' => collect(VoiceService::languages())
            ->only($live)
            ->map(fn (string $name, string $code) => ['code' => $code, 'name' => $name, 'hello' => $hello[$code] ?? null])
            ->values()]);
    }

    public function show(string $language): JsonResponse
    {
        abort_unless(isset(VoiceService::languages()[$language]), 404);

        $recordings = $this->live()->where('language', $language)->with('phrase')->get()
            ->sortBy(fn (VoiceRecording $r) => [$r->phrase->position, $r->phrase->english]);

        return response()->json(['data' => $recordings->map(fn (VoiceRecording $r) => [
            'english' => $r->phrase->english,
            'page' => $r->phrase->page,
            'emoji' => $r->phrase->emoji,
            'words' => $r->words,
            'file' => $r->file,
        ])->values(), 'unit_first' => VoiceService::unitFirst($language)]);
    }

    /** Sent as a file so iPhones can ask for parts of it, which they need to play sound. */
    public function audio(string $file): BinaryFileResponse
    {
        $recording = $this->live()->where('file', $file)->firstOrFail();
        $disk = Storage::disk(VoiceRecording::DISK);
        abort_unless($disk->exists($recording->path()), 404);

        return response()->file($disk->path($recording->path()), [
            'Content-Type' => 'audio/mpeg',
            'X-Content-Type-Options' => 'nosniff',
            // A new sound always gets a new name.
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    private function live(): Builder
    {
        return VoiceRecording::query()
            ->where('is_published', true)
            ->whereNotNull('file')
            ->whereIn('language', array_keys(VoiceService::languages()))
            ->whereHas('phrase', fn (Builder $q) => $q->where('is_active', true));
    }
}
