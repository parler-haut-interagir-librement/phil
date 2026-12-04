<?php

declare(strict_types=1);

namespace Phil\Invitations\Exception;

use InvalidArgumentException;

/**
 * A value the library refuses: an identifier, an address, a grant, a limit or a moment out of its bounds.
 */
final class InvalidInvitation extends InvalidArgumentException implements InvitationsExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
