<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain\Exception;

use Throwable;

/**
 * Every exception of the bundle; those of phil/listings pass through as they are.
 */
interface MatchmakingException extends Throwable
{
}
