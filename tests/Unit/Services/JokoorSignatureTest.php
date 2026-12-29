<?php

namespace Tests\Unit\Services;

use App\Services\PaymentGateways\Jokoor\JokoorSignature;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class JokoorSignatureTest extends TestCase
{
    private const SECRET = 'whsec_test_secret';
    private const BODY = '{"id":"evt_1","type":"payment.succeeded"}';

    private function header(int $t, string $body = self::BODY, string $secret = self::SECRET): string
    {
        return 't='.$t.',v1='.JokoorSignature::sign($body, $t, $secret);
    }

    #[Test]
    public function a_correctly_signed_payload_verifies(): void
    {
        $now = 1_800_000_000;

        $this->assertTrue(JokoorSignature::verify(self::BODY, $this->header($now), self::SECRET, 300, $now));
    }

    #[Test]
    public function a_tampered_body_is_rejected(): void
    {
        $now = 1_800_000_000;

        $this->assertFalse(JokoorSignature::verify(
            '{"id":"evt_1","type":"payment.succeeded","x":1}', $this->header($now), self::SECRET, 300, $now
        ));
    }

    #[Test]
    public function the_wrong_secret_is_rejected(): void
    {
        $now = 1_800_000_000;

        $this->assertFalse(JokoorSignature::verify(
            self::BODY, $this->header($now, secret: 'whsec_other'), self::SECRET, 300, $now
        ));
    }

    #[Test]
    public function a_stale_timestamp_is_rejected_to_prevent_replay(): void
    {
        $now = 1_800_000_000;

        $this->assertFalse(JokoorSignature::verify(self::BODY, $this->header($now - 301), self::SECRET, 300, $now));
    }

    #[Test]
    public function malformed_or_missing_headers_are_rejected(): void
    {
        foreach ([null, '', 'garbage', 'v1=abc', 't=abc,v1=def', 't=1800000000'] as $header) {
            $this->assertFalse(JokoorSignature::verify(self::BODY, $header, self::SECRET, 300, 1_800_000_000));
        }
    }
}
