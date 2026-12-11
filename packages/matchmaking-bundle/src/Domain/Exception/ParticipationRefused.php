<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain\Exception;

use DomainException;
use Phil\Listings\MemberId;

/**
 * The member may not take part in matchmaking: a minor without their guardian's consent, or a member below the
 * adult age, or of unknown age, on a site for adults only.
 */
final class ParticipationRefused extends DomainException implements MatchmakingException
{
    public static function for(MemberId $member): self
    {
        return new self(\sprintf('The member "%s" may not take part in matchmaking.', $member->value));
    }
}
