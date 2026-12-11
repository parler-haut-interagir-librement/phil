<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Infrastructure\Participation;

use Override;
use Phil\Listings\Contract\MemberAges;
use Phil\Listings\MemberId;
use Phil\MatchmakingBundle\Domain\Contract\Participation;
use Psr\Clock\ClockInterface;

/**
 * For a site that keeps no guardian consents: only a member whose age is known and at least the adult age takes
 * part, so that no minor is ever put in touch without a guardian.
 */
final readonly class AdultsOnlyParticipation implements Participation
{
    public function __construct(
        private MemberAges $ages,
        private int $adultAge,
        private ClockInterface $clock,
    ) {
    }

    #[Override]
    public function allows(MemberId $member): bool
    {
        $age = $this->ages->ageOf($member, $this->clock->now());

        return null !== $age && $age >= $this->adultAge;
    }
}
