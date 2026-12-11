<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Exception;

use Throwable;

/**
 * Every exception the library throws, so that an application maps them in one place.
 */
interface DigitalSignageException extends Throwable
{
}
