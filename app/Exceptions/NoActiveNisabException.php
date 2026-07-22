<?php

namespace App\Exceptions;

class NoActiveNisabException extends DomainException
{
    protected int $status = 409;

    public static function forCurrency(string $currency): self
    {
        return new self("No active Nisab rate is configured for currency [{$currency}].");
    }
}
