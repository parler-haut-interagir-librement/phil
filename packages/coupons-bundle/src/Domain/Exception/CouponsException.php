<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Domain\Exception;

use Throwable;

/**
 * What every exception of the bundle implements, for an application that catches them all at once.
 */
interface CouponsException extends Throwable
{
}
