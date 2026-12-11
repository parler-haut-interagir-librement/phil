<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain\Exception;

use DomainException;
use Phil\MatchmakingBundle\Domain\ExchangeId;

final class UnknownExchange extends DomainException implements MatchmakingException
{
    public static function for(ExchangeId $exchange): self
    {
        return new self(\sprintf('No exchange of contacts has the identifier "%s".', $exchange->value));
    }
}
