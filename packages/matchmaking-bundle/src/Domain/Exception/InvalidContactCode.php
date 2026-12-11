<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A scanned code offers no contact: not one of ours, altered, or expired. Its messages never echo the code.
 */
final class InvalidContactCode extends InvalidArgumentException implements MatchmakingException
{
    public static function malformed(): self
    {
        return new self('This is not a contact code.');
    }

    public static function forged(): self
    {
        return new self('This contact code was not issued by this site.');
    }

    public static function expired(): self
    {
        return new self('This contact code has expired; ask for a new one.');
    }

    public static function weakSecret(int $minimumBytes): self
    {
        return new self(\sprintf('A contact code is signed with a secret of at least %d bytes.', $minimumBytes));
    }
}
