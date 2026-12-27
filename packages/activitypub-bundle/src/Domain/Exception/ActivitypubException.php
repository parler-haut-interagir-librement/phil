<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\Exception;

use Throwable;

/**
 * Every exception the bundle throws, to catch them all at once.
 */
interface ActivitypubException extends Throwable
{
}
