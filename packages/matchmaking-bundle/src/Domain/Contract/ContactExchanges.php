<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain\Contract;

use Phil\Listings\MemberId;
use Phil\MatchmakingBundle\Domain\ContactExchange;
use Phil\MatchmakingBundle\Domain\ExchangeId;

/**
 * Where the exchanges of contacts live.
 */
interface ContactExchanges
{
    public function save(ContactExchange $exchange): void;

    public function get(ExchangeId $id): ?ContactExchange;

    /**
     * The exchange between the two members, whichever of them offered.
     */
    public function between(MemberId $one, MemberId $other): ?ContactExchange;

    /**
     * The member's exchanges, newest first, at most `$limit`.
     *
     * @return iterable<ContactExchange>
     */
    public function of(MemberId $member, int $limit): iterable;

    public function delete(ExchangeId $id): void;
}
