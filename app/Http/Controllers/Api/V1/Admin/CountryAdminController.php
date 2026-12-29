<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CountryResource;
use App\Http\Resources\OrganizationResource;
use App\Http\Resources\UserResource;
use App\Models\Country;
use App\Models\Organization;
use App\Services\CountryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Every change is owner-only (see routes), except a country's own Zakat al-Fitr terms. */
class CountryAdminController extends Controller
{
    public function __construct(private readonly CountryService $countries)
    {
    }

    /** The owner sees every country, a country admin only their own. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $countries = Country::query()
            ->when(! $user->isSuperAdmin(), fn ($q) => $q->whereKey($user->country_code))
            ->orderBy('created_at')->get();

        return response()->json(['data' => $countries->map(fn (Country $c) => $this->withChecklist($c)->resolve($request))]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge(array_map(
            fn ($value) => is_string($value) ? strtoupper(trim($value)) : $value,
            $request->only('code', 'currency'),
        ));
        $data = $request->validate([
            'code' => ['required', 'string', 'regex:/^[A-Z]{2}$/', 'unique:countries,code'],
            'name' => ['required', 'string', 'max:100'],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'phone_prefix' => ['required', 'string', 'regex:/^\+\d{1,4}$/'],
        ]);

        return $this->withChecklist($this->countries->create($data, $request->user()))->response()->setStatusCode(201);
    }

    public function status(Request $request, Country $country): CountryResource
    {
        $data = $request->validate(['status' => ['required', Rule::in([Country::STATUS_OPEN, Country::STATUS_PAUSED])]]);

        return $this->withChecklist($this->countries->changeStatus($country, $data['status'], $request->user()));
    }

    /** The owner, or an admin of that same country. */
    public function fitr(Request $request, Country $country): CountryResource
    {
        $user = $request->user();
        abort_unless($user->isSuperAdmin() || $user->country_code === $country->code, 403);
        $data = $request->validate([
            'food' => ['required', 'string', 'max:60'],
            'kg_per_person' => ['required', 'numeric', 'min:0.5', 'max:10'],
            'price_per_person' => ['nullable', 'numeric', 'min:0.01', 'max:1000000000'],
        ]);

        return $this->withChecklist($this->countries->setFitrTerms($country, $data, $user));
    }

    public function inviteAdmin(Request $request, Country $country): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        ]);

        return (new UserResource($this->countries->inviteAdmin($country, $data, $request->user())))->response()->setStatusCode(201);
    }

    public function makeMain(Request $request, Organization $organization): OrganizationResource
    {
        return new OrganizationResource($this->countries->makeMain($organization, $request->user()));
    }

    private function withChecklist(Country $country): CountryResource
    {
        return (new CountryResource($country))->withChecklist($this->countries->checklist($country));
    }
}
