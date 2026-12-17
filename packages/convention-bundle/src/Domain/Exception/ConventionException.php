<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Domain\Exception;

use Throwable;

/**
 * Every exception of the bundle; those of the calendar and of the bookings come from their own packages.
 */
interface ConventionException extends Throwable
{
}
