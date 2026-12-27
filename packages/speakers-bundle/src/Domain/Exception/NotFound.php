<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Exception;

use RuntimeException;

/**
 * The speaker, the event, the talk or the slides asked for do not exist, or are not open to who asks.
 */
final class NotFound extends RuntimeException implements SpeakersException
{
    public static function of(string $what): self
    {
        return new self(\sprintf('No such %s.', $what));
    }
}
