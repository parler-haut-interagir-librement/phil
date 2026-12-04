<?php

declare(strict_types=1);

namespace Phil\Invitations;

/**
 * An invitation read from its link, and its status at that moment: what the invitation page shows before the person
 * accepts or declines. Opening changes nothing.
 */
final readonly class OpenedInvitation
{
    public function __construct(
        public Invitation $invitation,
        public InvitationStatus $status,
    ) {
    }
}
