<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Unit\Fixture;

use Override;
use Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface;
use Phil\SeriesBundle\Domain\Model\Entry;
use Phil\SeriesBundle\Domain\Model\Reading;
use Phil\SeriesBundle\Domain\Model\Season;
use Phil\SeriesBundle\Domain\Model\Series;
use Phil\SeriesBundle\Domain\Model\SeriesStart;
use Phil\SeriesBundle\Domain\ValueObject\Target;
use Phil\SeriesBundle\Infrastructure\Memory\InMemorySeriesRepository;

/**
 * A store that keeps copies, as a store outside the process does: what a service changes on an object without saving
 * it is lost, and what it reads is a copy of its own.
 */
final readonly class CopyingRepository implements SeriesRepositoryInterface
{
    private InMemorySeriesRepository $kept;

    public function __construct()
    {
        $this->kept = new InMemorySeriesRepository();
    }

    #[Override]
    public function transactional(callable $work): mixed
    {
        return $this->kept->transactional($work);
    }

    #[Override]
    public function findSeries(string $id): ?Series
    {
        $found = $this->kept->findSeries($id);

        return $found instanceof Series ? clone $found : null;
    }

    #[Override]
    public function saveSeries(Series $series): void
    {
        $this->kept->saveSeries(clone $series);
    }

    #[Override]
    public function removeSeries(Series $series): void
    {
        $this->kept->removeSeries($series);
    }

    #[Override]
    public function findSeason(string $id): ?Season
    {
        $found = $this->kept->findSeason($id);

        return $found instanceof Season ? clone $found : null;
    }

    #[Override]
    public function seasons(string $seriesId): array
    {
        return $this->copies($this->kept->seasons($seriesId));
    }

    #[Override]
    public function countSeasons(string $seriesId): int
    {
        return $this->kept->countSeasons($seriesId);
    }

    #[Override]
    public function saveSeason(Season $season): void
    {
        $this->kept->saveSeason(clone $season);
    }

    #[Override]
    public function removeSeason(Season $season): void
    {
        $this->kept->removeSeason($season);
    }

    #[Override]
    public function findEntry(string $id): ?Entry
    {
        $found = $this->kept->findEntry($id);

        return $found instanceof Entry ? clone $found : null;
    }

    #[Override]
    public function findEntryByTarget(string $seriesId, Target $target): ?Entry
    {
        $found = $this->kept->findEntryByTarget($seriesId, $target);

        return $found instanceof Entry ? clone $found : null;
    }

    #[Override]
    public function entries(string $seriesId): array
    {
        return $this->copies($this->kept->entries($seriesId));
    }

    #[Override]
    public function countEntries(string $seriesId): int
    {
        return $this->kept->countEntries($seriesId);
    }

    #[Override]
    public function entriesOf(Target $target): array
    {
        return $this->copies($this->kept->entriesOf($target));
    }

    #[Override]
    public function saveEntry(Entry $entry): void
    {
        $this->kept->saveEntry(clone $entry);
    }

    #[Override]
    public function removeEntry(Entry $entry): void
    {
        $this->kept->removeEntry($entry);
    }

    #[Override]
    public function findStart(string $member, string $seriesId): ?SeriesStart
    {
        $found = $this->kept->findStart($member, $seriesId);

        return $found instanceof SeriesStart ? clone $found : null;
    }

    #[Override]
    public function saveStart(SeriesStart $start): void
    {
        $this->kept->saveStart(clone $start);
    }

    #[Override]
    public function findReading(string $member, Target $target): ?Reading
    {
        $found = $this->kept->findReading($member, $target);

        return $found instanceof Reading ? clone $found : null;
    }

    #[Override]
    public function saveReading(Reading $reading): void
    {
        $this->kept->saveReading(clone $reading);
    }

    #[Override]
    public function readingsIn(string $member, string $seriesId): array
    {
        return $this->copies($this->kept->readingsIn($member, $seriesId));
    }

    #[Override]
    public function startsOf(string $member): array
    {
        return $this->copies($this->kept->startsOf($member));
    }

    #[Override]
    public function readingsOf(string $member): array
    {
        return $this->copies($this->kept->readingsOf($member));
    }

    #[Override]
    public function forget(string $member): int
    {
        return $this->kept->forget($member);
    }

    /**
     * @template T of object
     *
     * @param list<T> $objects
     *
     * @return list<T>
     */
    private function copies(array $objects): array
    {
        return array_map(static fn (object $object): object => clone $object, $objects);
    }
}
