<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Exception;

use Throwable;

/**
 * Every exception of the bundle; those of phil/listings pass through as they are.
 */
interface ClassifiedsException extends Throwable
{
}
