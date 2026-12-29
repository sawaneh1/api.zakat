<?php

namespace App\Exceptions;

class InvalidCollectionTransitionException extends DomainException
{
    protected int $status = 422;

    public static function between(string $from, string $to): self
    {
        return new self("A collection cannot move from [{$from}] to [{$to}].");
    }
}
