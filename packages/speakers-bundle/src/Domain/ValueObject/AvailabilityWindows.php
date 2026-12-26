<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\ValueObject;

use Phil\Reservation\Interval;

/**
 * The spans someone is available in, in order, those that overlap or touch joined into one. An empty list is "never".
 */
final readonly class AvailabilityWindows
{
    /** @var list<Interval> */
    public array $intervals;

    /**
     * @param list<Interval> $intervals in any order
     */
    public function __construct(array $intervals)
    {
        usort($intervals, static fn (Interval $a, Interval $b): int => $a->from <=> $b->from);
        $joined = [];

        foreach ($intervals as $interval) {
            $last = array_last($joined);

            if ($last instanceof Interval && $interval->from <= $last->until) {
                array_pop($joined);
                $interval = new Interval($last->start, $interval->until > $last->until ? $interval->end : $last->end);
            }

            $joined[] = $interval;
        }

        $this->intervals = $joined;
    }

    /**
     * The spans both have.
     */
    public function intersect(self $other): self
    {
        $common = [];
        $mine = 0;
        $theirs = 0;

        while (isset($this->intervals[$mine], $other->intervals[$theirs])) {
            $a = $this->intervals[$mine];
            $b = $other->intervals[$theirs];

            if ($a->overlaps($b)) {
                $common[] = new Interval($a->from >= $b->from ? $a->start : $b->start, $a->until <= $b->until ? $a->end : $b->end);
            }

            if ($a->until <= $b->until) {
                ++$mine;
            } else {
                ++$theirs;
            }
        }

        return new self($common);
    }

    /**
     * What is left once other spans are taken.
     */
    public function without(self $taken): self
    {
        $left = [];

        foreach ($this->intervals as $interval) {
            $start = $interval->start;

            foreach ($taken->intervals as $busy) {
                if ($busy->until <= $start->getTimestamp()) {
                    continue;
                }

                if ($busy->from >= $interval->until) {
                    break;
                }

                if ($busy->from > $start->getTimestamp()) {
                    $left[] = new Interval($start, $busy->start);
                }

                $start = $busy->end;
            }

            if ($start->getTimestamp() < $interval->until) {
                $left[] = new Interval($start, $interval->end);
            }
        }

        return new self($left);
    }

    /**
     * The spans long enough to hold that many minutes.
     */
    public function atLeast(int $minutes): self
    {
        return new self(array_values(array_filter($this->intervals, static fn (Interval $interval): bool => $interval->seconds() >= 60 * $minutes)));
    }

    /**
     * Whether one of the spans holds this one whole.
     */
    public function cover(Interval $interval): bool
    {
        return array_any($this->intervals, static fn (Interval $window): bool => $window->covers($interval));
    }

    public function isEmpty(): bool
    {
        return [] === $this->intervals;
    }
}
