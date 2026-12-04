<?php

declare(strict_types=1);

namespace Phil\Invitations\Exception;

use RuntimeException;

/**
 * No invitation has this identifier.
 */
final class UnknownInvitation extends RuntimeException implements InvitationsExceptionInterface
{
    public static function withId(string $invitationId): self
    {
        return new self(\sprintf('No invitation has the identifier "%s".', $invitationId));
    }
}
