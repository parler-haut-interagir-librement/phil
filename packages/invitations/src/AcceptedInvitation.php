<?php

declare(strict_types=1);

namespace Phil\Invitations;

/**
 * An accepted invitation: the invitation after the use, the person's acceptance, and whether this call recorded it —
 * false when the same person accepted before, so that a second click applies the grant only once.
 */
final readonly class AcceptedInvitation
{
    public function __construct(
        public Invitation $invitation,
        public Acceptance $acceptance,
        public bool $isNew,
    ) {
    }

    public function grant(): Grant
    {
        return $this->invitation->grant;
    }
}
