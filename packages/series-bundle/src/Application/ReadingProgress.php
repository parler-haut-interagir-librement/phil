<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Application;

use DateTimeImmutable;
use Phil\SeriesBundle\Domain\Calendar;
use Phil\SeriesBundle\Domain\Enum\EntryState;
use Phil\SeriesBundle\Domain\Enum\Unlock;
use Phil\SeriesBundle\Domain\Model\Entry;
use Phil\SeriesBundle\Domain\Model\Series;

/**
 * A member's progress in a series: the state of each entry, the next one to read, how many are read, and the share
 * read, rounded down.
 */
final readonly class ReadingProgress
{
    public int $read;

    public int $total;

    public ?Entry $next;

    /**
     * @param list<EntryProgress> $entries by place
     */
    public function __construct(
        public Series $series,
        public array $entries,
        public ?DateTimeImmutable $startedAt,
    ) {
        $read = 0;
        $next = null;

        foreach ($entries as $progress) {
            if (EntryState::Read === $progress->state) {
                ++$read;
            } elseif (EntryState::Open === $progress->state) {
                $next ??= $progress->entry;
            }
        }

        $this->read = $read;
        $this->total = \count($entries);
        $this->next = $next;
    }

    /**
     * The progress of a member, from the entries of the series by place, the dates the member read their targets by
     * target key, and the date the member started.
     *
     * @param list<Entry>                      $entries
     * @param array<string, DateTimeImmutable> $readings
     */
    public static function of(Series $series, array $entries, array $readings, ?DateTimeImmutable $startedAt, DateTimeImmutable $now): self
    {
        $progress = [];
        $previousRead = null;

        foreach ($entries as $index => $entry) {
            $readAt = $readings[$entry->target()->key()] ?? null;
            [$known, $opensAt] = self::opening($series, $entry, $index, $previousRead, $startedAt);
            $state = match (true) {
                null !== $readAt => EntryState::Read,
                $known && (null === $opensAt || $opensAt <= $now) => EntryState::Open,
                default => EntryState::Locked,
            };
            $progress[] = new EntryProgress($entry, $state, $known ? $opensAt : null, $readAt);
            $previousRead = $readAt;
        }

        return new self($series, $progress, $startedAt);
    }

    /** The share of the entries read, from 0 to 100, rounded down. */
    public function percent(): int
    {
        return 0 === $this->total ? 0 : intdiv($this->read * 100, $this->total);
    }

    /** Whether the member read every entry of a series that has some. */
    public function isFinished(): bool
    {
        return 0 < $this->total && $this->read === $this->total;
    }

    /**
     * Whether the date the entry opens is known, and that date; null when it is open from the start.
     *
     * @return array{bool, ?DateTimeImmutable}
     */
    private static function opening(Series $series, Entry $entry, int $index, ?DateTimeImmutable $previousRead, ?DateTimeImmutable $startedAt): array
    {
        $own = $entry->opensAt();

        return match (true) {
            0 === $index, Unlock::Open === $series->unlock() => [true, $own],
            Unlock::Sequential === $series->unlock() => $previousRead instanceof DateTimeImmutable ? [true, self::later($own, $previousRead)] : [false, null],
            default => $startedAt instanceof DateTimeImmutable ? [true, self::later($own, Calendar::add($startedAt, (string) $series->dripInterval(), $index))] : [false, null],
        };
    }

    /** The later of the entry's own date, when it has one, and the date the way of opening sets. */
    private static function later(?DateTimeImmutable $own, DateTimeImmutable $set): DateTimeImmutable
    {
        return $own instanceof DateTimeImmutable ? max($own, $set) : $set;
    }
}
