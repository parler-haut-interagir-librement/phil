<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Application;

use Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface;
use Phil\SeriesBundle\Domain\Event\SeriesFinished;
use Phil\SeriesBundle\Domain\Exception\SeriesNotFound;
use Phil\SeriesBundle\Domain\Exception\TargetNotAllowed;
use Phil\SeriesBundle\Domain\Identifier;
use Phil\SeriesBundle\Domain\Model\Reading;
use Phil\SeriesBundle\Domain\Model\Series;
use Phil\SeriesBundle\Domain\Model\SeriesStart;
use Phil\SeriesBundle\Domain\ValueObject\Target;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * A member's reading: the day they started a series, the targets they read, counted in every series that holds them,
 * and their progress in a series. Reading the last entry of a series not read yet finishes it.
 */
final readonly class ReadingTracker
{
    public function __construct(
        private SeriesRepositoryInterface $repository,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * Starts the series for the member, now, when they had not started it: entries opened by drip count from that
     * day. A series already started keeps its day.
     *
     * @throws SeriesNotFound when no series goes by that identifier
     */
    public function start(string $member, string $seriesId): SeriesStart
    {
        $member = Identifier::member($member);

        return $this->repository->transactional(fn (): SeriesStart => $this->started($member, $this->series($seriesId)->id()));
    }

    /**
     * Saves that the member read the target, now; a target read already keeps its first reading. Every series that
     * holds the target counts it, and is started for the member when it was not; each series the reading finishes
     * dispatches `SeriesFinished`.
     *
     * @throws TargetNotAllowed when no series holds the target: nothing is kept without a reason
     */
    public function markRead(string $member, Target $target): Reading
    {
        $member = Identifier::member($member);

        [$reading, $finished] = $this->repository->transactional(function () use ($member, $target): array {
            $kept = $this->repository->findReading($member, $target);

            if ($kept instanceof Reading) {
                return [$kept, []];
            }

            $entries = $this->repository->entriesOf($target);

            if ([] === $entries) {
                throw TargetNotAllowed::inNoSeries($target->key());
            }

            $reading = new Reading(new Ulid()->toBase32(), $member, $target, $this->clock->now());
            $this->repository->saveReading($reading);
            $finished = [];

            foreach ($entries as $entry) {
                $this->started($member, $entry->seriesId());

                if (\count($this->repository->readingsIn($member, $entry->seriesId())) === $this->repository->countEntries($entry->seriesId())) {
                    $finished[] = $entry->seriesId();
                }
            }

            return [$reading, $finished];
        });

        foreach ($finished as $seriesId) {
            $this->events?->dispatch(new SeriesFinished($seriesId, $member));
        }

        return $reading;
    }

    /**
     * The member's progress in the series: each entry read, open or locked, the next one to read, the share read.
     *
     * @throws SeriesNotFound when no series goes by that identifier
     */
    public function progress(string $member, string $seriesId): ReadingProgress
    {
        $member = Identifier::member($member);
        $series = $this->series($seriesId);
        $readings = [];

        foreach ($this->repository->readingsIn($member, $series->id()) as $reading) {
            $readings[$reading->target()->key()] = $reading->readAt();
        }

        return ReadingProgress::of(
            $series,
            $this->repository->entries($series->id()),
            $readings,
            $this->repository->findStart($member, $series->id())?->startedAt(),
            $this->clock->now(),
        );
    }

    private function started(string $member, string $seriesId): SeriesStart
    {
        $start = $this->repository->findStart($member, $seriesId);

        if (!$start instanceof SeriesStart) {
            $start = new SeriesStart(new Ulid()->toBase32(), $member, $seriesId, $this->clock->now());
            $this->repository->saveStart($start);
        }

        return $start;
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
