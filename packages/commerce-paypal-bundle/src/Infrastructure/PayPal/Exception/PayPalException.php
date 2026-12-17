<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Infrastructure\PayPal\Exception;

use Throwable;

/**
 * Every exception of a call to PayPal: PayPal was not reached, or it refused the request.
 */
interface PayPalException extends Throwable
{
}
