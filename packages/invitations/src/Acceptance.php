<?php

declare(strict_types=1);

namespace Phil\Invitations;

use DateTimeImmutable;

/**
 * One person who accepted an invitation, and when: a shared link counts the people who joined through it.
 */
final readonly class Acceptance
{
    public function __construct(
        public string $invitationId,
        public string $member,
        public DateTimeImmutable $acceptedAt,
    ) {
        Identifier::invitation($invitationId);
        Identifier::member($member);
    }
}
