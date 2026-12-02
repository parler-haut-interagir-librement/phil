<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Domain\Event;

/**
 * A member's profile was created. It carries the member's identifier only.
 */
final readonly class ProfileCreated
{
    public function __construct(
        public string $member,
    ) {
    }
}
