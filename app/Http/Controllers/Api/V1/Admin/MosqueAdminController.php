<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\MosqueResource;
use App\Models\Mosque;
use App\Services\MosqueVerificationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MosqueAdminController extends Controller
{
    public function __construct(private readonly MosqueVerificationService $verification)
    {
    }

    /** All mosques regardless of verification status, optionally filtered. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('moderate', Mosque::class);

        $mosques = Mosque::query()
            ->when($request->filled('status'), fn ($q) => $q->where('verification_status', $request->query('status')))
            ->latest()
            ->paginate(20);

        return MosqueResource::collection($mosques);
    }

    public function verify(Request $request, Mosque $mosque): MosqueResource
    {
        $this->authorize('moderate', Mosque::class);

        return new MosqueResource($this->verification->verify($mosque, $request->user()));
    }

    public function reject(Request $request, Mosque $mosque): MosqueResource
    {
        $this->authorize('moderate', Mosque::class);

        return new MosqueResource($this->verification->reject($mosque, $request->user()));
    }
}
