<?php

namespace App\Exceptions;

/**
 * The payment provider could not be reached or rejected our request. The
 * donation stays pending, so the donor can retry without double-charging.
 */
class PaymentGatewayException extends DomainException
{
    protected int $status = 502;
}
