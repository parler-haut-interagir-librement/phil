<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Application;

use DateTimeImmutable;
use Phil\Listings\Contract\MemberAges;
use Phil\Listings\MemberId;

/**
 * The searcher's age, asked of the application once per search and only when a listing has a minimum age.
 *
 * @internal
 */
final class LazyAge
{
    private bool $known = false;

    private ?int $age = null;

    public function __construct(
        private readonly MemberAges $ages,
        private readonly MemberId $member,
        private readonly DateTimeImmutable $at,
    ) {
    }

    public function get(): ?int
    {
        if (!$this->known) {
            $this->age = $this->ages->ageOf($this->member, $this->at);
            $this->known = true;
        }

        return $this->age;
    }
}
