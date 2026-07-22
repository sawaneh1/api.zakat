<?php

namespace App\Exceptions;

class InvalidDonationException extends DomainException
{
    protected int $status = 422;
}
