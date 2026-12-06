<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Domain\Contract;

use Phil\SeriesBundle\Domain\Model\Entry;
use Phil\SeriesBundle\Domain\Model\Reading;
use Phil\SeriesBundle\Domain\Model\Season;
use Phil\SeriesBundle\Domain\Model\Series;
use Phil\SeriesBundle\Domain\Model\SeriesStart;
use Phil\SeriesBundle\Domain\ValueObject\Target;

/**
 * Where the series, their seasons and entries, and the members' starts and readings are kept. Each write is saved when
 * the method returns, or when the outermost `transactional()` call returns.
 */
interface SeriesRepositoryInterface
{
    /**
     * Runs the work as one unit: every write it makes is saved together, or none when it throws; the store stays
     * usable after a refusal.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function transactional(callable $work): mixed;

    public function findSeries(string $id): ?Series;

    public function saveSeries(Series $series): void;

    /** Removes the series with its seasons, its entries and the members' starts; the readings stay with their targets. */
    public function removeSeries(Series $series): void;

    public function findSeason(string $id): ?Season;

    /**
     * The seasons of the series, by place.
     *
     * @return list<Season>
     */
    public function seasons(string $seriesId): array;

    public function countSeasons(string $seriesId): int;

    public function saveSeason(Season $season): void;

    public function removeSeason(Season $season): void;

    public function findEntry(string $id): ?Entry;

    public function findEntryByTarget(string $seriesId, Target $target): ?Entry;

    /**
     * The entries of the series, by place.
     *
     * @return list<Entry>
     */
    public function entries(string $seriesId): array;

    public function countEntries(string $seriesId): int;

    /**
     * The entries of every series that holds the target, by series then identifier.
     *
     * @return list<Entry>
     */
    public function entriesOf(Target $target): array;

    public function saveEntry(Entry $entry): void;

    public function removeEntry(Entry $entry): void;

    public function findStart(string $member, string $seriesId): ?SeriesStart;

    public function saveStart(SeriesStart $start): void;

    public function findReading(string $member, Target $target): ?Reading;

    public function saveReading(Reading $reading): void;

    /**
     * The member's readings of the targets of the series' entries, by target type then identifier.
     *
     * @return list<Reading>
     */
    public function readingsIn(string $member, string $seriesId): array;

    /**
     * Every start of the member, the oldest first, then by identifier: for an access request.
     *
     * @return list<SeriesStart>
     */
    public function startsOf(string $member): array;

    /**
     * Every reading of the member, the oldest first, then by identifier: for an access request.
     *
     * @return list<Reading>
     */
    public function readingsOf(string $member): array;

    /**
     * Removes every start and every reading of the member, and returns how many rows went.
     */
    public function forget(string $member): int;
}
