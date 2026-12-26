<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Exception;

use Throwable;

/**
 * Every exception of the bundle: one `catch` covers them all.
 */
interface PodcastException extends Throwable
{
}
