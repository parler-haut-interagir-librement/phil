<?php

declare(strict_types=1);

namespace Phil\Shifts\Hours;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Shifts\Exception\InvalidShift;
use Phil\Shifts\Roster\PlaceStatus;
use Phil\Shifts\Roster\Roster;
use Phil\Shifts\Shift\Identifier;

/**
 * A volunteer's report of hours: the shifts they held whose window is over, by the day each started in the zone, with
 * the minutes served and weighted, and the totals — what a certificate of volunteer hours prints.
 *
 * A shift served is credited with the minutes its punches cover, when the volunteer clocked in, else with those it
 * counts. A punch on a shift the volunteer did not hold, or not over yet, is credited with nothing and listed apart, for
 * a coordinator to look at.
 */
final readonly class HoursReport
{
    /**
     * @param list<ReportLine> $lines     in the order the shifts start
     * @param list<Punch>      $unmatched the punches on no shift of the report
     */
    public function __construct(
        public string $volunteer,
        public string $zone,
        public array $lines,
        public int $scheduledMinutes,
        public int $servedMinutes,
        public int $weightedMinutes,
        public array $unmatched,
    ) {
    }

    /**
     * @param iterable<Roster> $rosters
     * @param iterable<Punch>  $punches the volunteer's; those of others are left out
     * @param ?string          $from    the first day of the report, `YYYY-MM-DD`, in the zone
     * @param ?string          $to      the last day, included
     *
     * @throws InvalidShift when the volunteer or a day is not one
     */
    public static function of(string $volunteer, iterable $rosters, iterable $punches, DateTimeZone $zone, DateTimeImmutable $now, ?string $from = null, ?string $to = null): self
    {
        Identifier::volunteer($volunteer);
        $first = null === $from ? null : LocalTime::date($from)->format('Y-m-d');
        $last = null === $to ? null : LocalTime::date($to)->format('Y-m-d');
        $within = static fn (string $day): bool => (null === $first || $day >= $first) && (null === $last || $day <= $last);

        $byShift = [];

        foreach ($punches as $punch) {
            if ($punch->volunteer === $volunteer) {
                $byShift[$punch->shiftId][] = $punch;
            }
        }

        $lines = [];
        $served = [];

        foreach ($rosters as $roster) {
            $shift = $roster->shift;

            if (!$shift->isOverAt($now) || PlaceStatus::Confirmed !== $roster->statusOf($volunteer)) {
                continue;
            }

            $served[] = $shift->id;
            $day = $shift->startsAt->setTimezone($zone)->format('Y-m-d');

            if (!$within($day)) {
                continue;
            }

            $shiftPunches = self::ordered($byShift[$shift->id] ?? []);
            $punched = [] === $shiftPunches ? null : Punch::covered($shiftPunches);
            $minutes = $punched ?? $shift->minutes;
            $lines[] = new ReportLine($shift->id, $shift->title, $day, $shift->startsAt, $shift->endsAt, $shift->minutes, $punched, $minutes, $shift->weigh($minutes), $shiftPunches);
        }

        usort($lines, static fn (ReportLine $a, ReportLine $b): int => [$a->startsAt, $a->shiftId] <=> [$b->startsAt, $b->shiftId]);
        $unmatched = [];

        foreach ($byShift as $shiftId => $shiftPunches) {
            foreach ($shiftPunches as $punch) {
                if (!\in_array($shiftId, $served, true) && $within($punch->clockedIn->setTimezone($zone)->format('Y-m-d'))) {
                    $unmatched[] = $punch;
                }
            }
        }

        return new self(
            $volunteer,
            $zone->getName(),
            $lines,
            array_sum(array_map(static fn (ReportLine $line): int => $line->scheduledMinutes, $lines)),
            array_sum(array_map(static fn (ReportLine $line): int => $line->servedMinutes, $lines)),
            array_sum(array_map(static fn (ReportLine $line): int => $line->weightedMinutes, $lines)),
            self::ordered($unmatched),
        );
    }

    /**
     * @param list<Punch> $punches
     *
     * @return list<Punch>
     */
    private static function ordered(array $punches): array
    {
        usort($punches, static fn (Punch $a, Punch $b): int => [$a->clockedIn, $a->clockedOut] <=> [$b->clockedIn, $b->clockedOut]);

        return $punches;
    }
}
