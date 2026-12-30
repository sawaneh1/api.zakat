<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveVoiceRequest;
use App\Http\Resources\VoicePhraseResource;
use App\Models\VoicePhrase;
use App\Models\VoiceRecording;
use App\Services\VoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class VoiceAdminController extends Controller
{
    public function __construct(private readonly VoiceService $voice)
    {
    }

    /** Every sentence with its words and recording in one language. */
    public function index(string $language): JsonResponse
    {
        $this->check($language);
        $phrases = VoicePhrase::query()->where('is_active', true)
            ->with(['recordings' => fn ($q) => $q->where('language', $language)])
            ->orderBy('position')->orderBy('created_at')->get();
        $live = VoiceRecording::query()->where('is_published', true)
            ->whereRelation('phrase', 'is_active', true)
            ->selectRaw('language, count(*) as total')->groupBy('language')->pluck('total', 'language');

        return response()->json([
            'data' => VoicePhraseResource::collection($phrases),
            'languages' => collect(VoiceService::languages())
                ->map(fn (string $name, string $code) => ['code' => $code, 'name' => $name, 'live' => (int) ($live[$code] ?? 0), 'unit_first' => VoiceService::unitFirst($code)])
                ->values(),
        ]);
    }

    public function save(SaveVoiceRequest $request, VoicePhrase $phrase, string $language): VoicePhraseResource
    {
        $this->check($language);
        $this->voice->save($phrase, $language, $request->validated('words'), $request->file('audio'), $request->user());

        return $this->one($phrase, $language);
    }

    public function publish(Request $request, VoicePhrase $phrase, string $language): VoicePhraseResource
    {
        $this->check($language);
        $published = $request->validate(['published' => ['required', 'boolean']])['published'];
        $this->voice->publish($phrase, $language, (bool) $published, $request->user());

        return $this->one($phrase, $language);
    }

    /** Lets an admin hear a recording before it is live. */
    public function audio(VoicePhrase $phrase, string $language): BinaryFileResponse
    {
        $path = $phrase->recordings()->where('language', $language)->first()?->path();
        abort_unless($path && Storage::disk(VoiceRecording::DISK)->exists($path), 404);

        return response()->file(Storage::disk(VoiceRecording::DISK)->path($path), [
            'Content-Type' => 'audio/mpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function storeWord(Request $request): JsonResponse
    {
        $data = $request->validate([
            'english' => ['required', 'string', 'max:200', 'unique:voice_phrases,english'],
            'emoji' => ['nullable', 'string', 'max:16'],
        ], ['english.unique' => 'This word is already in the list.']);
        $word = $this->voice->addWord(trim($data['english']), $data['emoji'] ?? null, $request->user());

        return (new VoicePhraseResource($word->load('recordings')))->response()->setStatusCode(201);
    }

    public function destroyWord(Request $request, VoicePhrase $phrase): JsonResponse
    {
        $this->voice->removeWord($phrase, $request->user());

        return response()->json(['message' => 'Word removed.']);
    }

    private function check(string $language): void
    {
        abort_unless(isset(VoiceService::languages()[$language]), 404);
    }

    private function one(VoicePhrase $phrase, string $language): VoicePhraseResource
    {
        return new VoicePhraseResource($phrase->fresh()->load(['recordings' => fn ($q) => $q->where('language', $language)]));
    }
}
