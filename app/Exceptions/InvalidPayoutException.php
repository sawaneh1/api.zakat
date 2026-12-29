<?php

namespace App\Exceptions;

class InvalidPayoutException extends DomainException
{
    protected int $status = 422;
}
