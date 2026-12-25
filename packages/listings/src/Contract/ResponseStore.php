<?php

declare(strict_types=1);

namespace Phil\Listings\Contract;

use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Phil\Listings\Response;

/**
 * Where the responses to the listings live.
 */
interface ResponseStore
{
    /**
     * How many responses to the listing are open: pending or accepted.
     */
    public function countOpen(ListingId $listing): int;

    /**
     * Whether the member has an open response to the listing.
     */
    public function hasOpen(ListingId $listing, MemberId $respondent): bool;

    /**
     * Writes a new response, unless one already has its identifier: then it changes nothing and answers false. The
     * check and the write are one step, an `INSERT` under a unique key for instance, so that of two requests at the
     * same instant only one is answered true.
     */
    public function add(Response $response): bool;

    /**
     * Writes the change of a response {@see self::add()} wrote.
     */
    public function save(Response $response): void;
}
