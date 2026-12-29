<?php

namespace App\Services\Sms;

interface SmsSender
{
    /** Send a text message. Implementations must never throw on delivery failure. */
    public function send(string $phone, string $message): bool;
}
