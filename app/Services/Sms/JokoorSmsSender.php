<?php

namespace App\Services\Sms;

use App\Exceptions\PaymentGatewayException;
use App\Services\PaymentGateways\Jokoor\JokoorClient;
use Illuminate\Support\Facades\Log;

/** Sends through Jokoor SMS. Requires a LIVE secret key (sk_live_…). */
class JokoorSmsSender implements SmsSender
{
    public function __construct(private readonly JokoorClient $client)
    {
    }

    public function send(string $phone, string $message): bool
    {
        try {
            $this->client->sendSms($this->e164($phone), $message, config('zakat.sms.sender_id'));

            return true;
        } catch (PaymentGatewayException $e) {
            Log::warning('SMS could not be sent', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /** Gambian numbers are 7 digits; add +220 when the country code is missing. */
    private function e164(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($phone, '+')) {
            return '+'.$digits;
        }

        return strlen($digits) === 7 ? '+220'.$digits : '+'.$digits;
    }
}
