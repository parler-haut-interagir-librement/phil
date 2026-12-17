<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Domain\Membership;

use DateTimeImmutable;

/**
 * What scanning a member card tells: the membership's status, level and end, and nothing about the member.
 */
final readonly class CardCheck
{
    public function __construct(
        public MembershipStatus $status,
        public string $level,
        public ?DateTimeImmutable $validUntil,
    ) {
    }
}
