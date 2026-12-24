<?php

declare(strict_types=1);

namespace Phil\ContactSync\Exception;

use RuntimeException;
use Throwable;

/**
 * The CardDAV server could not be reached, refused a request, or answered with what cannot be read. The message names
 * the operation and the status, never an address, a credential nor a card.
 */
final class CardDavError extends RuntimeException implements ContactSyncException
{
    public function __construct(
        string $message,
        public readonly string $operation,
        public readonly int $status,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }

    public static function unreachable(string $operation, Throwable $previous): self
    {
        return new self(\sprintf('The CardDAV server could not be reached for %s.', $operation), $operation, 0, $previous);
    }

    public static function answered(string $operation, int $status): self
    {
        return new self(\sprintf('The CardDAV server answered %d to %s.', $status, $operation), $operation, $status);
    }

    public static function malformed(string $operation, int $status, string $why, ?Throwable $previous = null): self
    {
        return new self(\sprintf('The CardDAV server answered %s with what cannot be read: %s', $operation, $why), $operation, $status, $previous);
    }

    public static function beyond(string $operation, int $cards, int $bytes): self
    {
        return new self(\sprintf('The CardDAV server answered %s with more than one pull gathers, %d cards or %d bytes: read the address book page by page with changes() and cards(), or raise the limits.', $operation, $cards, $bytes), $operation, 207);
    }
}
