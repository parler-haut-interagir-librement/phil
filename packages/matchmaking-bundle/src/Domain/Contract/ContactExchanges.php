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
    /**
     * Writes a new exchange, unless one already has its identifier or its pair of members: then it changes nothing and
     * answers false. The check and the write are one step, so that of two requests at the same instant only one is
     * answered true.
     */
    public function add(ContactExchange $exchange): bool;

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
