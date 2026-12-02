<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Domain\Event;

/**
 * A member changed their profile: its name, its audience, its parts or its fields. It carries the member's identifier only.
 */
final readonly class ProfileUpdated
{
    public function __construct(
        public string $member,
    ) {
    }
}
