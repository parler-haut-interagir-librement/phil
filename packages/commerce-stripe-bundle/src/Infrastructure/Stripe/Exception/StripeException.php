<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Infrastructure\Stripe\Exception;

use Throwable;

/**
 * Every exception of a call to Stripe: Stripe was not reached, or it refused the request.
 */
interface StripeException extends Throwable
{
}
