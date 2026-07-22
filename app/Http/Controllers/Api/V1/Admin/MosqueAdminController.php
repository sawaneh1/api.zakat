<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\MosqueResource;
use App\Models\Mosque;
use App\Services\MosqueVerificationService;
use Illuminate\Http\Request;

class MosqueAdminController extends Controller
{
    public function __construct(private readonly MosqueVerificationService $verification)
    {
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
