<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Domain\Event;

/**
 * A member who manages members allowed someone removed to come back on their own.
 */
final readonly class RemovalLifted
{
    public function __construct(
        public string $organizationId,
        public string $memberId,
        public string $actorId,
    ) {
    }
}
