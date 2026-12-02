<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Domain\Event;

/**
 * A member changed the name they go by; the name left is in the history the moderators read. It carries the member's identifier only.
 */
final readonly class DisplayNameChanged
{
    public function __construct(
        public string $member,
    ) {
    }
}
