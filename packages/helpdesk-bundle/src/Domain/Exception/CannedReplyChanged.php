<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Domain\Exception;

use RuntimeException;

/**
 * A canned reply whose text is no longer the one the agent read: nothing is sent.
 */
final class CannedReplyChanged extends RuntimeException implements HelpdeskException
{
    public static function of(string $id): self
    {
        return new self(\sprintf('The canned reply "%s" changed since it was read; it was not sent.', $id));
    }
}
