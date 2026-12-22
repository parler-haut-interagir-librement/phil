<?php

declare(strict_types=1);

namespace Phil\Shifts\Hours;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Shifts\Exception\InvalidShift;
use Phil\Shifts\Shift\Identifier;
use Phil\Shifts\Shift\Shift;

/**
 * A stretch a volunteer served on a shift, from the instant they clocked in to the instant they clocked out, both in
 * UTC: its minutes are those elapsed, so that a stretch across the repeated hour counts it, and one across the skipped
 * hour does not. A shift may have several, around a break.
 *
 * The bounds: it ends 1 to 1,440 minutes after it starts.
 */
final readonly class Punch
{
    public const int MAX_MINUTES = 1440;

    public DateTimeImmutable $clockedIn;

    public DateTimeImmutable $clockedOut;

    /**
     * @throws InvalidShift when an identifier is not one, or the stretch is empty or longer than a day
     */
    public function __construct(
        public string $shiftId,
        public string $volunteer,
        DateTimeImmutable $clockedIn,
        DateTimeImmutable $clockedOut,
    ) {
        Identifier::key($shiftId, 'shift');
        Identifier::volunteer($volunteer);
        $this->clockedIn = $clockedIn->setTimezone(new DateTimeZone('UTC'));
        $this->clockedOut = $clockedOut->setTimezone(new DateTimeZone('UTC'));
        $minutes = $this->minutes();

        if ($minutes < 1 || $minutes > self::MAX_MINUTES) {
            throw InvalidShift::because('A punch ends 1 to 1,440 minutes after it starts.');
        }
    }

    /**
     * A punch written as the zone's clock showed it, `HH:MM` to `HH:MM`, attached to the shift: the time clocked in
     * falls on the day nearest the shift's window — 00:30 on a shift from 22:00 to 02:00 is the morning after it
     * started —, and the time clocked out on the first day after it, so that 22:00 to 02:00 lasts 4 hours.
     *
     * @throws InvalidShift when a time is not one or is skipped that day, or the punch is refused
     */
    public static function at(Shift $shift, string $volunteer, DateTimeZone $zone, string $in, string $out, Occurrence $inOccurrence = Occurrence::Earlier, Occurrence $outOccurrence = Occurrence::Earlier): self
    {
        $clockedIn = LocalTime::resolve(self::nearestDay($shift, $zone, LocalTime::time($in)), $in, $zone, $inOccurrence);
        $inDay = $clockedIn->setTimezone($zone)->format('Y-m-d');
        $clockedOut = LocalTime::resolve($inDay, $out, $zone, $outOccurrence);

        if ($clockedOut <= $clockedIn) {
            $clockedOut = LocalTime::resolve(LocalTime::date($inDay)->modify('+1 day')->format('Y-m-d'), $out, $zone, $outOccurrence);
        }

        return new self($shift->id, $volunteer, $clockedIn, $clockedOut);
    }

    /**
     * The minutes elapsed between the instants clocked in and out, whole.
     */
    public function minutes(): int
    {
        return intdiv($this->clockedOut->getTimestamp() - $this->clockedIn->getTimestamp(), 60);
    }

    /**
     * The minutes the punches cover, each minute once: two punches that overlap — clocked twice — do not count twice.
     *
     * @param iterable<self> $punches
     */
    public static function covered(iterable $punches): int
    {
        $stretches = [];

        foreach ($punches as $punch) {
            $stretches[] = [$punch->clockedIn->getTimestamp(), $punch->clockedOut->getTimestamp()];
        }

        sort($stretches);
        $seconds = 0;
        $reached = \PHP_INT_MIN;

        foreach ($stretches as [$from, $to]) {
            $from = max($from, $reached);

            if ($to > $from) {
                $seconds += $to - $from;
                $reached = $to;
            }
        }

        return intdiv($seconds, 60);
    }

    /**
     * The day, in the zone, on which the time falls nearest the shift's window, compared as the clock shows them, so
     * that a time skipped that day is refused rather than moved to the next.
     */
    private static function nearestDay(Shift $shift, DateTimeZone $zone, string $time): string
    {
        $wall = static fn (DateTimeImmutable $instant): int => new DateTimeImmutable($instant->setTimezone($zone)->format('Y-m-d H:i'), new DateTimeZone('UTC'))->getTimestamp();
        $from = $wall($shift->startsAt);
        $to = $wall($shift->endsAt);
        $day = $shift->startsAt->setTimezone($zone)->format('Y-m-d');
        $nearest = $day;
        $distance = \PHP_INT_MAX;

        foreach ([$day, LocalTime::date($day)->modify('+1 day')->format('Y-m-d'), LocalTime::date($day)->modify('-1 day')->format('Y-m-d')] as $candidate) {
            $at = LocalTime::date($candidate)->modify($time)->getTimestamp();
            // Negative within the window: the time furthest inside it wins, which only a window of a whole day lets two
            // days share.
            $away = max($from - $at, $at - $to);

            if ($away < $distance) {
                $nearest = $candidate;
                $distance = $away;
            }
        }

        return $nearest;
    }
}
