<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Domain\Exception;

use Throwable;

/**
 * Every exception of the bundle, for whoever catches them all.
 */
interface LiveStreamException extends Throwable
{
}
