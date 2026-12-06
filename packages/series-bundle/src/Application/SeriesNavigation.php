<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Application;

use DateTimeImmutable;
use Phil\SeriesBundle\Domain\Calendar;
use Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface;
use Phil\SeriesBundle\Domain\Enum\SeriesStatus;
use Phil\SeriesBundle\Domain\Exception\SeriesNotFound;
use Phil\SeriesBundle\Domain\Identifier;
use Phil\SeriesBundle\Domain\Model\Entry;
use Phil\SeriesBundle\Domain\Model\Series;
use Phil\SeriesBundle\Domain\ValueObject\Target;
use Psr\Clock\ClockInterface;

/**
 * What a reader sees of a series: its table of contents, the previous and next entries of one of them, the series that
 * hold a target, and the date the next entry is expected.
 */
final readonly class SeriesNavigation
{
    public function __construct(
        private SeriesRepositoryInterface $repository,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws SeriesNotFound when no series goes by that identifier
     */
    public function tableOfContents(string $seriesId): TableOfContents
    {
        $series = $this->series($seriesId);

        return new TableOfContents($series, $this->repository->seasons($series->id()), $this->repository->entries($series->id()));
    }

    /**
     * The entry of the target in the series, with the one before it and the one after it.
     *
     * @throws SeriesNotFound when no series goes by that identifier, or it holds no entry for the target
     */
    public function neighbours(string $seriesId, Target $target): Neighbours
    {
        $entries = $this->repository->entries($this->series($seriesId)->id());

        foreach ($entries as $index => $entry) {
            if ($entry->target()->key() === $target->key()) {
                return new Neighbours($entries[$index - 1] ?? null, $entry, $entries[$index + 1] ?? null, \count($entries));
            }
        }

        throw SeriesNotFound::target($target->key());
    }

    /**
     * The entries of every series that holds the target, each with its place: a target sits in as many series as the
     * application wants.
     *
     * @return list<Entry>
     */
    public function entriesOf(Target $target): array
    {
        return $this->repository->entriesOf($target);
    }

    /**
     * When the next entry is expected: one cadence after the latest entry already out, for an ongoing series that
     * announces a cadence and has an entry out; null otherwise.
     */
    public function nextExpected(string $seriesId): ?DateTimeImmutable
    {
        $series = $this->series($seriesId);
        $cadence = $series->cadence();

        if (null === $cadence || SeriesStatus::Ongoing !== $series->status()) {
            return null;
        }

        $now = $this->clock->now();
        $latest = null;

        foreach ($this->repository->entries($series->id()) as $entry) {
            $out = $entry->publishedAt();

            if ($out <= $now) {
                $latest = null === $latest ? $out : max($latest, $out);
            }
        }

        return null === $latest ? null : Calendar::add($latest, $cadence, 1);
    }

    private function series(string $seriesId): Series
    {
        $series = $this->repository->findSeries(Identifier::id($seriesId, 'series'));

        if (!$series instanceof Series) {
            throw SeriesNotFound::series($seriesId);
        }

        return $series;
    }
}
