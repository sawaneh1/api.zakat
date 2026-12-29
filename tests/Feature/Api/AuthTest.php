<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_guest_can_register_and_receives_a_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Aisha',
            'email' => 'aisha@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['user' => ['id', 'name', 'email', 'role'], 'token'])
            ->assertJsonPath('user.role', 'donor');
        $this->assertDatabaseHas('users', ['email' => 'aisha@example.com', 'role' => 'donor']);
    }

    #[Test]
    public function registration_cannot_self_assign_super_admin(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Hacker',
            'email' => 'hacker@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'super_admin',
        ])->assertUnprocessable()->assertJsonValidationErrors('role');
    }

    #[Test]
    public function registration_requires_email_or_phone(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'NoContact',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertUnprocessable();
    }

    #[Test]
    public function a_user_can_log_in_with_valid_credentials(): void
    {
        User::factory()->create(['email' => 'ali@example.com']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ali@example.com',
            'password' => 'password',
        ])->assertOk()->assertJsonStructure(['token']);
    }

    #[Test]
    public function login_fails_with_bad_credentials(): void
    {
        User::factory()->create(['email' => 'ali@example.com']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ali@example.com',
            'password' => 'wrong',
        ])->assertUnprocessable();
    }

    #[Test]
    public function me_returns_the_authenticated_user(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }

    #[Test]
    public function me_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    #[Test]
    public function a_user_can_log_out(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/logout')->assertOk();
    }

    #[Test]
    public function the_reset_email_links_to_the_web_app(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        config(['app.frontend_url' => 'https://myzakat.test']);
        $user = User::factory()->create(['email' => 'reset@example.com']);

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'reset@example.com'])->assertOk();

        \Illuminate\Support\Facades\Notification::assertSentTo($user, \Illuminate\Auth\Notifications\ResetPassword::class,
            function ($notification) use ($user) {
                $url = $notification->toMail($user)->actionUrl;

                return str_starts_with($url, 'https://myzakat.test/reset-password?token=')
                    && str_contains($url, 'email=reset%40example.com');
            });
    }

    #[Test]
    public function forgot_password_returns_a_generic_message(): void
    {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])
            ->assertOk()
            ->assertJsonStructure(['message']);
    }

    #[Test]
    public function a_user_can_reset_their_password_with_a_valid_token(): void
    {
        $user = User::factory()->create(['email' => 'reset@example.com']);
        $token = Password::createToken($user);

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => 'reset@example.com',
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertOk();

        // The new password now works.
        $this->postJson('/api/v1/auth/login', [
            'email' => 'reset@example.com',
            'password' => 'brand-new-pass',
        ])->assertOk();
    }

    #[Test]
    public function reset_password_rejects_an_invalid_token(): void
    {
        User::factory()->create(['email' => 'reset@example.com']);

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => 'not-a-real-token',
            'email' => 'reset@example.com',
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertUnprocessable();
    }

    #[Test]
    public function a_signed_link_verifies_an_email(): void
    {
        $user = User::factory()->unverified()->create();

        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $this->getJson($url)->assertOk();
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    #[Test]
    public function a_tampered_verification_hash_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();

        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1('wrong@example.com'),
        ]);

        $this->getJson($url)->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    #[Test]
    public function an_authenticated_user_can_request_a_verification_email(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/email/verification-notification')->assertOk();

        Notification::assertSentTo($user, VerifyEmail::class);
    }
}
