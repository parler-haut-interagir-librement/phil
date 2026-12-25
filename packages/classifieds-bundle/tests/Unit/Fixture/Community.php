<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Phil\ClassifiedsBundle\Application\Contract\SuspendedMembers;
use Phil\Listings\Contract\BlockList;
use Phil\Listings\Contract\MemberAges;
use Phil\Listings\MemberId;

/**
 * What an application knows of its members: their ages, who blocked whom, who is suspended.
 */
final class Community implements BlockList, MemberAges, SuspendedMembers
{
    /** @var array<string, int> */
    public array $ages = [];

    /** @var list<string> */
    public array $suspended = [];

    /** @var list<array{string, string}> who blocked, and whom */
    public array $blocks = [];

    #[Override]
    public function isBlocked(MemberId $one, MemberId $other): bool
    {
        return \in_array([$one->value, $other->value], $this->blocks, true) || \in_array([$other->value, $one->value], $this->blocks, true);
    }

    #[Override]
    public function ageOf(MemberId $member, DateTimeImmutable $at): ?int
    {
        return $this->ages[$member->value] ?? null;
    }

    #[Override]
    public function isSuspended(MemberId $member): bool
    {
        return \in_array($member->value, $this->suspended, true);
    }
}
