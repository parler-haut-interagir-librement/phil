<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain\Exception;

use DomainException;

/**
 * An exchange of contacts, or a change to one, that the rules refuse: one's own code, a blocked member, a member
 * outside the exchange.
 */
final class ExchangeRefused extends DomainException implements MatchmakingException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
