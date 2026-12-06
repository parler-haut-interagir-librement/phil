<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Application;

use DateTimeImmutable;
use Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface;
use Phil\SeriesBundle\Domain\Event\EntryAdded;
use Phil\SeriesBundle\Domain\Exception\SeriesNotFound;
use Phil\SeriesBundle\Domain\Exception\SeriesRuleBroken;
use Phil\SeriesBundle\Domain\Exception\TargetNotAllowed;
use Phil\SeriesBundle\Domain\Identifier;
use Phil\SeriesBundle\Domain\Model\Entry;
use Phil\SeriesBundle\Domain\Model\Season;
use Phil\SeriesBundle\Domain\Model\Series;
use Phil\SeriesBundle\Domain\ValueObject\Target;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * The entries of a series: a target once per series, in as many series as the application wants, each with its place.
 * The order is said by before and after, never by a number typed in: the places go from 1 without a gap, and are
 * numbered again at each move and removal.
 */
final readonly class SeriesEntries
{
    public const int MAX_ENTRIES = 10_000;

    /** @var array<string, string> */
    private array $targetTypes;

    /**
     * @param list<string> $targetTypes the target types put in series; every type when empty
     */
    public function __construct(
        private SeriesRepositoryInterface $repository,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        array $targetTypes = [],
    ) {
        $types = [];

        foreach ($targetTypes as $type) {
            $types[$type] = Identifier::type($type);
        }

        $this->targetTypes = $types;
    }

    /**
     * Adds the target at the end of the series, or of one of its seasons — the last one when none is named —, with
     * the title it has and the date it opens, if it has one.
     *
     * @throws SeriesNotFound   when no series, or no season of the series, goes by that identifier
     * @throws TargetNotAllowed when the type is not put in series, or the series already holds the target
     * @throws SeriesRuleBroken when the series holds as many entries as allowed
     */
    public function add(string $seriesId, Target $target, string $title, ?string $seasonId = null, ?DateTimeImmutable $opensAt = null): Entry
    {
        if ([] !== $this->targetTypes && !isset($this->targetTypes[$target->type])) {
            throw TargetNotAllowed::type($target->type);
        }

        $title = Identifier::title($title);

        $entry = $this->repository->transactional(function () use ($seriesId, $target, $title, $seasonId, $opensAt): Entry {
            $series = $this->series($seriesId);

            if ($this->repository->findEntryByTarget($series->id(), $target) instanceof Entry) {
                throw TargetNotAllowed::alreadyInSeries($target->key());
            }

            $entries = $this->repository->entries($series->id());

            if (\count($entries) >= self::MAX_ENTRIES) {
                throw SeriesRuleBroken::tooManyEntries(self::MAX_ENTRIES);
            }

            $season = $this->seasonFor($series, $seasonId);
            $at = $season instanceof Season ? $this->endOf($season, $entries) : \count($entries);
            $entry = new Entry(new Ulid()->toBase32(), $series->id(), $target, $title, $at + 1, $this->clock->now());
            $entry->place($entry->position(), $season?->id());
            $entry->schedule($opensAt);

            $this->repository->saveEntry($entry);

            foreach (\array_slice($entries, $at) as $later) {
                $later->place($later->position() + 1, $later->seasonId());
                $this->repository->saveEntry($later);
            }

            return $entry;
        });

        $this->events?->dispatch(new EntryAdded($entry->seriesId(), $entry->id(), $target->type, $target->id));

        return $entry;
    }

    /**
     * @throws SeriesNotFound when no entry goes by that identifier
     */
    public function get(string $entryId): Entry
    {
        $entry = $this->repository->findEntry(Identifier::id($entryId, 'entry'));

        if (!$entry instanceof Entry) {
            throw SeriesNotFound::entry($entryId);
        }

        return $entry;
    }

    /**
     * The entry of the series for the target.
     *
     * @throws SeriesNotFound when the series holds no entry for the target
     */
    public function find(string $seriesId, Target $target): Entry
    {
        $entry = $this->repository->findEntryByTarget(Identifier::id($seriesId, 'series'), $target);

        if (!$entry instanceof Entry) {
            throw SeriesNotFound::target($target->key());
        }

        return $entry;
    }

    /** Gives the entry the title its target has now. */
    public function retitle(string $entryId, string $title): Entry
    {
        $entry = $this->get($entryId);
        $entry->retitle($title);

        $this->repository->saveEntry($entry);

        return $entry;
    }

    /** Sets the date the entry opens, or opens it from the start when null. */
    public function schedule(string $entryId, ?DateTimeImmutable $opensAt): Entry
    {
        $entry = $this->get($entryId);
        $entry->schedule($opensAt);

        $this->repository->saveEntry($entry);

        return $entry;
    }

    /**
     * Moves the entry just before another of its series, into the season of that one.
     */
    public function moveBefore(string $entryId, string $anchorId): Entry
    {
        return $this->move($entryId, $anchorId, false);
    }

    /**
     * Moves the entry just after another of its series, into the season of that one.
     */
    public function moveAfter(string $entryId, string $anchorId): Entry
    {
        return $this->move($entryId, $anchorId, true);
    }

    /**
     * Moves the entry to the end of a season of its series.
     *
     * @throws SeriesNotFound when no season of the series goes by that identifier
     */
    public function moveToSeason(string $entryId, string $seasonId): Entry
    {
        return $this->repository->transactional(function () use ($entryId, $seasonId): Entry {
            $entry = $this->get($entryId);
            $season = $this->seasonFor($this->series($entry->seriesId()), $seasonId);
            \assert($season instanceof Season);

            $entry->place($entry->position(), $season->id());
            $others = array_filter($this->repository->entries($entry->seriesId()), static fn (Entry $other): bool => $other->id() !== $entry->id());
            $this->save($entry, Ordering::bySeason([...$others, $entry], $this->repository->seasons($entry->seriesId())));

            return $entry;
        });
    }

    /**
     * Removes the entry; the entries after it move up. The members' readings of its target stay.
     */
    public function remove(string $entryId): void
    {
        $this->repository->transactional(function () use ($entryId): void {
            $entry = $this->get($entryId);
            $this->repository->removeEntry($entry);

            foreach (Ordering::placed($this->repository->entries($entry->seriesId())) as $moved) {
                $this->repository->saveEntry($moved);
            }
        });
    }

    private function move(string $entryId, string $anchorId, bool $after): Entry
    {
        return $this->repository->transactional(function () use ($entryId, $anchorId, $after): Entry {
            $entry = $this->get($entryId);
            $anchor = $this->get($anchorId);

            if ($anchor->seriesId() !== $entry->seriesId()) {
                throw SeriesNotFound::entry($anchorId);
            }

            if ($anchor->id() === $entry->id()) {
                return $entry;
            }

            $entry->place($entry->position(), $anchor->seasonId());
            $this->save($entry, Ordering::moved($this->repository->entries($entry->seriesId()), $entry, $anchor, $after));

            return $entry;
        });
    }

    /**
     * Saves the entry changed, then places the entries in their new order and saves those whose place changed.
     *
     * @param list<Entry> $entries
     */
    private function save(Entry $entry, array $entries): void
    {
        $this->repository->saveEntry($entry);

        foreach (Ordering::placed($entries) as $moved) {
            $this->repository->saveEntry($moved);
        }
    }

    /**
     * The place just after the last entry of the season, or where the season begins when it holds none: the entries of
     * the seasons before it come first.
     *
     * @param list<Entry> $entries
     */
    private function endOf(Season $season, array $entries): int
    {
        $before = [];

        foreach ($this->repository->seasons($season->seriesId()) as $other) {
            if ($other->position() <= $season->position()) {
                $before[] = $other->id();
            }
        }

        return \count(array_filter($entries, static fn (Entry $entry): bool => \in_array($entry->seasonId(), $before, true)));
    }

    /**
     * The season an entry goes in: the one named, of the series, or the last one when none is named; none when the
     * series has no season.
     */
    private function seasonFor(Series $series, ?string $seasonId): ?Season
    {
        $seasons = $this->repository->seasons($series->id());

        if (null === $seasonId) {
            return [] === $seasons ? null : $seasons[\count($seasons) - 1];
        }

        $season = $this->repository->findSeason(Identifier::id($seasonId, 'season'));

        if (!$season instanceof Season || $season->seriesId() !== $series->id()) {
            throw SeriesNotFound::season($seasonId);
        }

        return $season;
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
