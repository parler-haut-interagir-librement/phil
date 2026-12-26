<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\Exception;

use RuntimeException;

/**
 * A handle no server knows, or an actor the site does not have.
 */
final class ActorNotFound extends RuntimeException implements ActivitypubException
{
    public static function handle(string $handle): self
    {
        return new self(\sprintf('No actor goes by "%s".', $handle));
    }
}
