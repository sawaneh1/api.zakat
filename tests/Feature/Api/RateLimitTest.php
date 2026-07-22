<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_auth_endpoints_are_throttled(): void
    {
        // The 'auth' limiter allows 10 requests/min per IP.
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'someone@example.com',
                'password' => 'x',
            ]);
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => 'someone@example.com',
            'password' => 'x',
        ])->assertStatus(429);
    }
}
