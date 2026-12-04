<?php

declare(strict_types=1);

namespace Phil\Invitations;

/**
 * Why an invitation cannot be accepted or declined. An unknown link, a revoked, declined or expired invitation and a
 * personal invitation another person accepted all read `Ended`, so that a link tells nothing more than that it no longer
 * opens.
 */
enum Refusal: string
{
    case Ended = 'ended';
    case Full = 'full';
    case AddressRequired = 'address_required';
    case AddressMismatch = 'address_mismatch';
    case DomainNotAllowed = 'domain_not_allowed';
    case OwnInvitation = 'own_invitation';

    public function explanation(): string
    {
        return match ($this) {
            self::Ended => 'This invitation no longer opens.',
            self::Full => 'This invitation has been used as many times as it allows.',
            self::AddressRequired => 'This invitation asks for a verified email address.',
            self::AddressMismatch => 'This invitation was sent to another email address.',
            self::DomainNotAllowed => 'This invitation is for email addresses of other domains.',
            self::OwnInvitation => 'An inviter does not accept their own invitation.',
        };
    }
}
