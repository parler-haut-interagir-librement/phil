<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Infrastructure\Imap\Exception;

use Phil\InboundMailBundle\Domain\Exception\InboundMailExceptionInterface;
use RuntimeException;

/**
 * The IMAP server could not be reached, refused a command, or answered outside the protocol or the limits.
 */
final class ImapFailed extends RuntimeException implements InboundMailExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
