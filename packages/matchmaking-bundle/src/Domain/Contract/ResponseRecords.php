<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\Listings\MemberId;
use Phil\Listings\ResponseId;
use Phil\MatchmakingBundle\Domain\ResponseRecord;

/**
 * What matchmaking keeps of each response, beside the listings: its deadline, decision, reason and attendance. The
 * bundle checks again whatever a store narrows a read to, so a store may return more than asked, never less.
 */
interface ResponseRecords
{
    public function saveRecord(ResponseRecord $record): void;

    public function record(ResponseId $response): ?ResponseRecord;

    /**
     * Pending applications whose answer deadline came at or before the instant, soonest first, at most `$limit`.
     *
     * @return iterable<ResponseRecord>
     */
    public function overdue(DateTimeImmutable $at, int $limit): iterable;

    /**
     * The applications to the author's listings that were accepted or declined, latest decision first, at most
     * `$limit`.
     *
     * @return iterable<ResponseRecord>
     */
    public function decisionsFor(MemberId $author, int $limit): iterable;
}
