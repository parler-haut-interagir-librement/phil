<?php

declare(strict_types=1);

namespace Phil\ContactSync\Exception;

use RuntimeException;

/**
 * The server no longer knows the synchronization token (RFC 6578, `DAV:valid-sync-token`): the address book is read
 * again from the start, without a token, and compared with what the application holds.
 */
final class InvalidSyncToken extends RuntimeException implements ContactSyncException
{
    public static function expired(): self
    {
        return new self('The server no longer accepts the synchronization token: read the address book again without one.');
    }
}
