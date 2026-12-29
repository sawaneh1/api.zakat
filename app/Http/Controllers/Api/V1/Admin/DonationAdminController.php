<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\DonationResource;
use App\Models\Donation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DonationAdminController extends Controller
{
    /** All donations (newest first), optionally filtered by status or type. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $donations = Donation::query()
            ->with('organization')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('donation_type'), fn ($q) => $q->where('donation_type', $request->query('donation_type')))
            ->latest()
            ->paginate(20);

        return DonationResource::collection($donations);
    }
}
