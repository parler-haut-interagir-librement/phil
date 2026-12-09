<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Domain\Contract;

use Phil\TimelineBundle\Domain\ValueObject\Entry;

/**
 * Where the entries of timelines come from: the entries kept by the bundle, the events of a calendar, the articles
 * of a site. A service of this interface is a source under the name it gives.
 */
interface EntrySourceInterface
{
    /**
     * The name timelines give in their `sources`: a lowercase letter, then lowercase letters, digits, "_" or "-".
     */
    public function name(): string;

    /**
     * The entries of a timeline, in any order, at most as many as the limit: the bundle reads no more.
     *
     * @param positive-int $limit
     *
     * @return iterable<Entry>
     */
    public function entries(string $timeline, int $limit): iterable;
}
