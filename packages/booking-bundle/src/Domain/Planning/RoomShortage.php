<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain\Planning;

use DateTimeZone;
use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\Reservation\Booking;
use Phil\Reservation\Interval;

/**
 * Compares the interchangeable rooms planned with the sessions held at once, as IRanges' `disjointBins` sorts spans
 * into groups that do not overlap. A session that ends at 14:00 frees its room at 14:00, as `Interval` excludes its
 * end; the rooms are taken as ready again at once. Each session holds as many rooms as its booking's quantity.
 */
final readonly class RoomShortage
{
    /**
     * @throws InvalidDefinition when the rooms are fewer than zero
     */
    public function __construct(
        public int $rooms,
    ) {
        if ($rooms < 0) {
            throw InvalidDefinition::because(\sprintf('A plan has zero rooms or more, not %d.', $rooms));
        }
    }

    /**
     * The most rooms the sessions hold at once: the fewest that hold them all.
     *
     * @param iterable<Booking> $sessions
     */
    public static function needed(iterable $sessions): int
    {
        $peak = 0;

        foreach (self::loads(self::spans($sessions)) as [, $load]) {
            $peak = max($peak, $load);
        }

        return $peak;
    }

    /**
     * Each stretch when the sessions need more rooms than the plan has, with the sessions that meet it.
     *
     * @param iterable<Booking> $sessions
     *
     * @return list<Shortage> by start
     */
    public function find(iterable $sessions): array
    {
        $spans = self::spans($sessions);

        if ([] === $spans) {
            return [];
        }

        $timezone = $spans[0]->interval->start->getTimezone();
        $shortages = [];
        $from = null;

        foreach (self::loads($spans) as [$moment, $load]) {
            if ($load > $this->rooms) {
                $from ??= $moment;
            } elseif (null !== $from) {
                $shortages[] = $this->shortage($spans, $from, $moment, $timezone);
                $from = null;
            }
        }

        return $shortages;
    }

    /**
     * The rooms missing are read from the sessions that meet the stretch alone: outside it the rooms suffice, so their
     * peak is the stretch's.
     *
     * @param list<Booking> $spans
     */
    private function shortage(array $spans, int $from, int $until, DateTimeZone $timezone): Shortage
    {
        $span = Interval::ofTimestamps($from, $until, $timezone);
        $sessions = array_values(array_filter($spans, static fn (Booking $session): bool => $session->interval->overlaps($span)));

        return new Shortage($span, self::needed($sessions) - $this->rooms, array_map(static fn (Booking $session): string => $session->id, $sessions));
    }

    /**
     * @param iterable<Booking> $sessions
     *
     * @return list<Booking> by start, then by identifier
     */
    private static function spans(iterable $sessions): array
    {
        $spans = iterator_to_array($sessions, false);
        usort($spans, static fn (Booking $one, Booking $other): int => [$one->interval->from, $one->id] <=> [$other->interval->from, $other->id]);

        return $spans;
    }

    /**
     * The rooms held from each moment the count changes, in order; the last moment frees every room.
     *
     * @param list<Booking> $spans
     *
     * @return list<array{int, int}>
     */
    private static function loads(array $spans): array
    {
        $deltas = [];

        foreach ($spans as $session) {
            $deltas[$session->interval->from] = ($deltas[$session->interval->from] ?? 0) + $session->quantity;
            $deltas[$session->interval->until] = ($deltas[$session->interval->until] ?? 0) - $session->quantity;
        }

        ksort($deltas);
        $load = 0;
        $loads = [];

        foreach ($deltas as $moment => $delta) {
            $load += $delta;
            $loads[] = [$moment, $load];
        }

        return $loads;
    }
}
