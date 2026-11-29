<?php

declare(strict_types=1);

namespace Phil\VirtualQueue\Exception;

use Throwable;

/**
 * Every exception the library throws, for an application that catches them together.
 */
interface VirtualQueueExceptionInterface extends Throwable
{
}
