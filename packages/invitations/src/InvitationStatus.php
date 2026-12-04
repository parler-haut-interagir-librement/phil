<?php

declare(strict_types=1);

namespace Phil\Invitations;

/**
 * Where an invitation stands at a moment. The first that holds wins: revoked, declined, accepted (a personal invitation
 * once used), full (a shared invitation used as many times as it allows), expired, pending.
 */
enum InvitationStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Full = 'full';
    case Declined = 'declined';
    case Revoked = 'revoked';
    case Expired = 'expired';

    /**
     * Whether the invitation may still be accepted.
     */
    public function isOpen(): bool
    {
        return self::Pending === $this;
    }
}
