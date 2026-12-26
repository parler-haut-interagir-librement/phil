<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Exception;

use RuntimeException;

/**
 * The podcast or the episode asked for does not exist.
 */
final class NotFound extends RuntimeException implements PodcastException
{
    public static function of(string $what): self
    {
        return new self(\sprintf('No such %s.', $what));
    }
}
