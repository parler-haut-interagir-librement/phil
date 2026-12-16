<?php

declare(strict_types=1);

namespace Phil\AgeGate\Exception;

use Throwable;

/**
 * Every exception the library throws, so that an application maps them in one place.
 */
interface AgeGateException extends Throwable
{
}
