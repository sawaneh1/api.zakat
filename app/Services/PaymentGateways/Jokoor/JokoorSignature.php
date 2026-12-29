<?php

namespace App\Services\PaymentGateways\Jokoor;

/**
 * Verifies the `Jokoor-Signature` webhook header.
 *
 * Format: `t=<unix timestamp>,v1=<hex HMAC-SHA256 of "<t>.<raw body>">`, keyed
 * with the endpoint's whsec_ secret. Timestamps outside the tolerance window
 * are rejected so a captured delivery cannot be replayed.
 */
class JokoorSignature
{
    public static function verify(
        string $payload,
        ?string $header,
        string $secret,
        int $toleranceSeconds = 300,
        ?int $now = null,
    ): bool {
        if ($header === null || $header === '' || $secret === '') {
            return false;
        }

        $parts = [];
        foreach (explode(',', $header) as $pair) {
            $kv = explode('=', $pair, 2);
            if (count($kv) === 2) {
                $parts[trim($kv[0])] = trim($kv[1]);
            }
        }

        $timestamp = $parts['t'] ?? '';
        $signature = $parts['v1'] ?? '';

        if ($signature === '' || ! ctype_digit($timestamp)) {
            return false;
        }

        if (abs(($now ?? time()) - (int) $timestamp) > $toleranceSeconds) {
            return false;
        }

        return hash_equals(self::sign($payload, (int) $timestamp, $secret), $signature);
    }

    /** Build the expected v1 signature (also used by tests to sign payloads). */
    public static function sign(string $payload, int $timestamp, string $secret): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
    }
}
