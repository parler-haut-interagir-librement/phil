<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Domain\Event;

/**
 * A member's profile was erased, with its fields and its history of names. It carries the member's identifier only.
 */
final readonly class ProfileErased
{
    public function __construct(
        public string $member,
    ) {
    }
}
