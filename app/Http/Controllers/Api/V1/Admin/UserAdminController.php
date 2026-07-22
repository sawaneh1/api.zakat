<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateUserStatusRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserAdminController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return UserResource::collection(User::query()->latest()->paginate(50));
    }

    /** Update a user's role (the admin route middleware guards access). */
    public function updateStatus(UpdateUserStatusRequest $request, User $user): UserResource
    {
        $user->update($request->validated());

        return new UserResource($user);
    }
}
