<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Infrastructure\Memory;

use Override;
use Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface;
use Phil\SeriesBundle\Domain\Model\Entry;
use Phil\SeriesBundle\Domain\Model\Reading;
use Phil\SeriesBundle\Domain\Model\Season;
use Phil\SeriesBundle\Domain\Model\Series;
use Phil\SeriesBundle\Domain\Model\SeriesStart;
use Phil\SeriesBundle\Domain\ValueObject\Target;

/**
 * The series in memory, for tests and demonstrations: the objects saved are kept as they are, and lost with the
 * process. A transaction runs its work as it comes, without undoing it when it throws.
 */
final class InMemorySeriesRepository implements SeriesRepositoryInterface
{
    /** @var array<string, Series> */
    private array $series = [];

    /** @var array<string, Season> */
    private array $seasons = [];

    /** @var array<string, Entry> */
    private array $entries = [];

    /** @var array<string, SeriesStart> */
    private array $starts = [];

    /** @var array<string, Reading> */
    private array $readings = [];

    #[Override]
    public function transactional(callable $work): mixed
    {
        return $work();
    }

    #[Override]
    public function findSeries(string $id): ?Series
    {
        return $this->series[$id] ?? null;
    }

    #[Override]
    public function saveSeries(Series $series): void
    {
        $this->series[$series->id()] = $series;
    }

    #[Override]
    public function removeSeries(Series $series): void
    {
        $id = $series->id();
        $this->seasons = array_filter($this->seasons, static fn (Season $season): bool => $season->seriesId() !== $id);
        $this->entries = array_filter($this->entries, static fn (Entry $entry): bool => $entry->seriesId() !== $id);
        $this->starts = array_filter($this->starts, static fn (SeriesStart $start): bool => $start->seriesId() !== $id);
        unset($this->series[$id]);
    }

    #[Override]
    public function findSeason(string $id): ?Season
    {
        return $this->seasons[$id] ?? null;
    }

    #[Override]
    public function seasons(string $seriesId): array
    {
        $seasons = array_filter($this->seasons, static fn (Season $season): bool => $season->seriesId() === $seriesId);
        usort($seasons, static fn (Season $a, Season $b): int => [$a->position(), $a->id()] <=> [$b->position(), $b->id()]);

        return $seasons;
    }

    #[Override]
    public function countSeasons(string $seriesId): int
    {
        return \count($this->seasons($seriesId));
    }

    #[Override]
    public function saveSeason(Season $season): void
    {
        $this->seasons[$season->id()] = $season;
    }

    #[Override]
    public function removeSeason(Season $season): void
    {
        unset($this->seasons[$season->id()]);
    }

    #[Override]
    public function findEntry(string $id): ?Entry
    {
        return $this->entries[$id] ?? null;
    }

    #[Override]
    public function findEntryByTarget(string $seriesId, Target $target): ?Entry
    {
        foreach ($this->entries as $entry) {
            if ($entry->seriesId() === $seriesId && $entry->target()->key() === $target->key()) {
                return $entry;
            }
        }

        return null;
    }

    #[Override]
    public function entries(string $seriesId): array
    {
        $entries = array_filter($this->entries, static fn (Entry $entry): bool => $entry->seriesId() === $seriesId);
        usort($entries, static fn (Entry $a, Entry $b): int => [$a->position(), $a->id()] <=> [$b->position(), $b->id()]);

        return $entries;
    }

    #[Override]
    public function countEntries(string $seriesId): int
    {
        return \count($this->entries($seriesId));
    }

    #[Override]
    public function entriesOf(Target $target): array
    {
        $entries = array_filter($this->entries, static fn (Entry $entry): bool => $entry->target()->key() === $target->key());
        usort($entries, static fn (Entry $a, Entry $b): int => [$a->seriesId(), $a->id()] <=> [$b->seriesId(), $b->id()]);

        return $entries;
    }

    #[Override]
    public function saveEntry(Entry $entry): void
    {
        $this->entries[$entry->id()] = $entry;
    }

    #[Override]
    public function removeEntry(Entry $entry): void
    {
        unset($this->entries[$entry->id()]);
    }

    #[Override]
    public function findStart(string $member, string $seriesId): ?SeriesStart
    {
        foreach ($this->starts as $start) {
            if ($start->member() === $member && $start->seriesId() === $seriesId) {
                return $start;
            }
        }

        return null;
    }

    #[Override]
    public function saveStart(SeriesStart $start): void
    {
        $this->starts[$start->id()] = $start;
    }

    #[Override]
    public function findReading(string $member, Target $target): ?Reading
    {
        foreach ($this->readings as $reading) {
            if ($reading->member() === $member && $reading->target()->key() === $target->key()) {
                return $reading;
            }
        }

        return null;
    }

    #[Override]
    public function saveReading(Reading $reading): void
    {
        $this->readings[$reading->id()] = $reading;
    }

    #[Override]
    public function readingsIn(string $member, string $seriesId): array
    {
        $keys = [];

        foreach ($this->entries($seriesId) as $entry) {
            $key = $entry->target()->key();
            $keys[$key] = $key;
        }

        $readings = array_filter($this->readings, static fn (Reading $reading): bool => $reading->member() === $member && isset($keys[$reading->target()->key()]));
        usort($readings, static fn (Reading $a, Reading $b): int => $a->target()->type === $b->target()->type ? strcmp($a->target()->id, $b->target()->id) : strcmp($a->target()->type, $b->target()->type));

        return $readings;
    }

    #[Override]
    public function startsOf(string $member): array
    {
        $starts = array_filter($this->starts, static fn (SeriesStart $start): bool => $start->member() === $member);
        usort($starts, static fn (SeriesStart $a, SeriesStart $b): int => [$a->startedAt(), $a->id()] <=> [$b->startedAt(), $b->id()]);

        return $starts;
    }

    #[Override]
    public function readingsOf(string $member): array
    {
        $readings = array_filter($this->readings, static fn (Reading $reading): bool => $reading->member() === $member);
        usort($readings, static fn (Reading $a, Reading $b): int => [$a->readAt(), $a->id()] <=> [$b->readAt(), $b->id()]);

        return $readings;
    }

    #[Override]
    public function forget(string $member): int
    {
        $before = \count($this->starts) + \count($this->readings);
        $this->starts = array_filter($this->starts, static fn (SeriesStart $start): bool => $start->member() !== $member);
        $this->readings = array_filter($this->readings, static fn (Reading $reading): bool => $reading->member() !== $member);

        return $before - \count($this->starts) - \count($this->readings);
    }
}
