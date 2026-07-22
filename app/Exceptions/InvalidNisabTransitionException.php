<?php

namespace App\Exceptions;

class InvalidNisabTransitionException extends DomainException
{
    protected int $status = 422;
}
