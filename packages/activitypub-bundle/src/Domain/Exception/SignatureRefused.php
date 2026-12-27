<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\Exception;

use RuntimeException;

/**
 * A request whose HTTP signature is missing, malformed, stale or false: answered 401, never processed.
 */
final class SignatureRefused extends RuntimeException implements ActivitypubException
{
    public static function because(string $reason): self
    {
        return new self('The HTTP signature is refused: '.$reason.'.');
    }
}
