<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;

/** Development driver: writes the message to the log instead of sending it. */
class LogSmsSender implements SmsSender
{
    public function send(string $phone, string $message): bool
    {
        Log::info('SMS (log driver)', ['to' => $phone, 'message' => $message]);

        return true;
    }
}
