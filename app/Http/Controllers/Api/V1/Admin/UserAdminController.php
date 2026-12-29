<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateUserStatusRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\UserAdminService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserAdminController extends Controller
{
    public function __construct(private readonly UserAdminService $users)
    {
    }

    public function index(): AnonymousResourceCollection
    {
        return UserResource::collection(User::query()->inCurrentCountry()
            // Country admins do not see the platform owner's account.
            ->when(! request()->user()->isSuperAdmin(), fn ($q) => $q->whereNot('role', User::ROLE_SUPER_ADMIN))
            ->latest()->paginate(50));
    }

    /** Update a user's role (the admin route middleware guards access). */
    public function updateStatus(UpdateUserStatusRequest $request, User $user): UserResource
    {
        $updated = $this->users->updateRole($user, $request->validated()['role'], $request->user());

        return new UserResource($updated);
    }
}
