<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        // refresh() loads database defaults such as the donor role.
        $user = User::create($request->validated())->refresh();

        return $this->tokenResponse($user, 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        // Phone numbers are not unique (two countries can share one), so every
        // match is tried and the password decides whose account it is.
        $user = User::query()
            ->when($request->filled('email'), fn ($q) => $q->where('email', $request->input('email')))
            ->when($request->filled('phone'), fn ($q) => $q->where('phone', $request->input('phone')))
            ->oldest()->limit(5)->get()
            ->first(fn (User $match) => $match->password && Hash::check($request->input('password'), $match->password));

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        return $this->tokenResponse($user, 200);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    /** Where SMS about their requests goes. Someone with no email signs in with it, so they cannot remove it. */
    public function updatePhone(Request $request): UserResource
    {
        $user = $request->user();
        $data = $request->validate(
            ['phone' => [$user->email ? 'nullable' : 'required', 'string', PhoneNumber::RULE]],
            ['phone.regex' => 'Write a phone number, for example 712 3456.'],
        );
        $user->update(['phone' => $data['phone'] ?? null]);

        return new UserResource($user);
    }

    /**
     * A giver who now needs help. Anyone may pick this role when signing up, so
     * switching grants nothing extra; other roles are never changed here.
     */
    public function becomeSeeker(Request $request): UserResource
    {
        $user = $request->user();
        abort_unless(in_array($user->role, [User::ROLE_DONOR, User::ROLE_INDIVIDUAL_SEEKER], true), 403);
        $user->update(['role' => User::ROLE_INDIVIDUAL_SEEKER]);

        return new UserResource($user);
    }

    /**
     * Trigger a password reset. Always returns the same message regardless of
     * whether the email exists, so the endpoint cannot be used to enumerate
     * registered accounts.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        // Mail runs on the log driver until a real mailer is configured.
        Password::sendResetLink($request->only('email'));

        return response()->json([
            'message' => 'If an account exists for that email, a reset link has been sent.',
        ]);
    }

    /** Complete a password reset using the token emailed to the user. */
    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill(['password' => $password])->save();
                $user->setRememberToken(Str::random(60));
                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PasswordReset) {
            throw ValidationException::withMessages(['email' => [__($status)]]);
        }

        return response()->json(['message' => __($status)]);
    }

    /** Verify an email address via a signed URL (no auth token required). */
    public function verifyEmail(Request $request, string $id, string $hash): JsonResponse
    {
        $user = User::findOrFail($id);

        if (! hash_equals($hash, sha1($user->getEmailForVerification()))) {
            abort(403, 'Invalid verification link.');
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        return response()->json(['message' => 'Email verified.']);
    }

    /** Resend the email verification link to the authenticated user. */
    public function sendEmailVerification(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Email already verified.']);
        }

        $user->sendEmailVerificationNotification();

        return response()->json(['message' => 'Verification link sent.']);
    }

    private function tokenResponse(User $user, int $status): JsonResponse
    {
        $token = $user->createToken('api')->plainTextToken;

        return response()->json([
            'user' => new UserResource($user),
            'token' => $token,
            'token_type' => 'Bearer',
        ], $status);
    }
}
