<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Phil\Listings\Contract\BlockList;
use Phil\Listings\Contract\MemberAges;
use Phil\Listings\MemberId;
use Phil\MatchmakingBundle\Domain\Contract\Participation;

/**
 * The members of a test: their ages, their blocks, and who may take part.
 */
final class Members implements BlockList, MemberAges, Participation
{
    /** @var array<string, int> */
    public array $ages = [];

    /** @var list<array{string, string}> */
    public array $blocks = [];

    /** @var list<string> */
    public array $refused = [];

    public int $ageQuestions = 0;

    #[Override]
    public function isBlocked(MemberId $one, MemberId $other): bool
    {
        foreach ($this->blocks as [$blocker, $blocked]) {
            if (($blocker === $one->value && $blocked === $other->value) || ($blocker === $other->value && $blocked === $one->value)) {
                return true;
            }
        }

        return false;
    }

    #[Override]
    public function ageOf(MemberId $member, DateTimeImmutable $at): ?int
    {
        ++$this->ageQuestions;

        return $this->ages[$member->value] ?? null;
    }

    #[Override]
    public function allows(MemberId $member): bool
    {
        return !\in_array($member->value, $this->refused, true);
    }
}
