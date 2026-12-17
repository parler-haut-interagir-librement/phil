<?php

declare(strict_types=1);

namespace Phil\OpenData\Exception;

use Throwable;

/**
 * Every exception the library throws, so that an application maps them in one place.
 */
interface OpenDataException extends Throwable
{
}
