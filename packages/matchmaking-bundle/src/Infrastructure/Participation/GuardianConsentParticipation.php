<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Infrastructure\Participation;

use Override;
use Phil\GuardianConsent\Feature;
use Phil\GuardianConsent\GuardianConsent;
use Phil\GuardianConsent\MemberId as ConsentMember;
use Phil\Listings\MemberId;
use Phil\MatchmakingBundle\Domain\Contract\Participation;

/**
 * A member takes part unless phil/guardian-consent keeps them as a minor without consent to the feature: below the
 * age of consent, only once a guardian granted it; past it, once they confirmed their own choices.
 */
final readonly class GuardianConsentParticipation implements Participation
{
    public function __construct(
        private GuardianConsent $consent,
        private Feature $feature,
    ) {
    }

    #[Override]
    public function allows(MemberId $member): bool
    {
        return $this->consent->allows(new ConsentMember($member->value), $this->feature);
    }
}
