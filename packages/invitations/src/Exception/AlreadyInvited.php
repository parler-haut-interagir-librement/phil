<?php

declare(strict_types=1);

namespace Phil\Invitations\Exception;

use RuntimeException;

/**
 * The address already holds a pending or an accepted invitation to the scope: resend the pending one instead.
 */
final class AlreadyInvited extends RuntimeException implements InvitationsExceptionInterface
{
    public function __construct(string $message, public readonly string $invitationId)
    {
        parent::__construct($message);
    }

    public static function pending(string $scope, string $invitationId): self
    {
        return new self(\sprintf('This address already holds a pending invitation to "%s": resend it instead.', $scope), $invitationId);
    }

    public static function accepted(string $scope, string $invitationId): self
    {
        return new self(\sprintf('This address already accepted an invitation to "%s".', $scope), $invitationId);
    }
}
