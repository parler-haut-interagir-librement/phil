<?php

declare(strict_types=1);

namespace Phil\ShiftsBundle\Application;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Shifts\Event\ShiftCompleted;
use Phil\Shifts\Exception\InvalidShift;
use Phil\Shifts\Exception\ShiftRefused;
use Phil\Shifts\Hours\Completions;
use Phil\Shifts\Hours\HoursReport;
use Phil\Shifts\Hours\Occurrence;
use Phil\Shifts\Hours\Punch;
use Phil\Shifts\Roster\PlaceStatus;
use Phil\ShiftsBundle\Application\Exception\RequestRefused;
use Phil\ShiftsBundle\Domain\Repository\PunchRepository;
use Phil\ShiftsBundle\Domain\Repository\RosterRepository;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The hours served: the punches a coordinator records for a volunteer who held a place, written as the configured time
 * zone's clock showed them, the report of a volunteer's hours, and the `ShiftCompleted` events.
 *
 * Run regularly, `complete()` dispatches, for each shift ended over the last 30 days, a ShiftCompleted for each
 * volunteer who held a place, once: a punch recorded after it changes the report, not the event already dispatched.
 */
final readonly class Hours
{
    /** How far back a run looks for shifts ended: the first run after an install does not reward a past season. */
    public const int COMPLETION_DAYS = 30;

    /** The shifts one run completes at most; the next run takes the rest. */
    public const int COMPLETIONS = 200;

    private DateTimeZone $zone;

    public function __construct(
        private PunchRepository $punches,
        private RosterRepository $rosters,
        private ClockInterface $clock,
        string $timeZone = 'UTC',
        private ?EventDispatcherInterface $events = null,
    ) {
        $this->zone = new DateTimeZone($timeZone);
    }

    /**
     * Records a punch of a volunteer who held a place on the shift, once it ended. The times are those of the clock:
     * after midnight on a night shift, they fall on the morning after it started; in the hour repeated when the clocks
     * fall back, the occurrence says which.
     *
     * @param string $in  the time clocked in, `HH:MM`
     * @param string $out the time clocked out, `HH:MM`
     *
     * @return ?Punch the punch, or null when it was recorded already
     *
     * @throws RequestRefused with `shifts.unknown_shift`, or `shifts.not_started` before the punch ended
     * @throws ShiftRefused   with `shift.not_on_roster` when the volunteer held no place on it
     * @throws InvalidShift   when a time is not one or is skipped that day, or the punch is longer than a day
     */
    public function punch(string $shiftId, string $volunteer, string $in, string $out, string $coordinator, Occurrence $inOccurrence = Occurrence::Earlier, Occurrence $outOccurrence = Occurrence::Earlier): ?Punch
    {
        $roster = ($this->rosters->find($shiftId) ?? throw new RequestRefused(RequestRefused::UNKNOWN_SHIFT))->roster;

        if (PlaceStatus::Confirmed !== $roster->statusOf($volunteer)) {
            throw ShiftRefused::because(ShiftRefused::NOT_ON_ROSTER);
        }

        $punch = Punch::at($roster->shift, $volunteer, $this->zone, $in, $out, $inOccurrence, $outOccurrence);

        if ($punch->clockedOut > $this->clock->now()) {
            throw new RequestRefused(RequestRefused::NOT_STARTED);
        }

        return $this->punches->add($punch, $coordinator) ? $punch : null;
    }

    /**
     * Deletes a punch recorded by mistake; false when there was none.
     */
    public function forget(string $shiftId, string $volunteer, DateTimeImmutable $clockedIn): bool
    {
        return $this->punches->remove($shiftId, $volunteer, $clockedIn);
    }

    /**
     * @return list<Punch> the punches on the shift, in the order they were clocked in
     *
     * @phpstan-impure
     */
    public function ofShift(string $shiftId): array
    {
        return $this->punches->ofShift($shiftId);
    }

    /**
     * The volunteer's report of hours, by the day each shift started in the configured time zone.
     *
     * @param ?string $from the first day, `YYYY-MM-DD`
     * @param ?string $to   the last day, included
     *
     * @throws InvalidShift when a day is not one
     *
     * @phpstan-impure
     */
    public function report(string $volunteer, ?string $from = null, ?string $to = null): HoursReport
    {
        return HoursReport::of($volunteer, $this->rosters->ofVolunteer($volunteer), $this->punches->ofVolunteer($volunteer), $this->zone, $this->clock->now(), $from, $to);
    }

    /**
     * Dispatches the completions of the shifts ended since the last run, each shift once.
     *
     * @return list<ShiftCompleted>
     */
    public function complete(): array
    {
        $now = $this->clock->now();
        $completed = [];

        foreach ($this->punches->toComplete($now->modify(\sprintf('-%d days', self::COMPLETION_DAYS)), $now, self::COMPLETIONS) as $roster) {
            // Marked first: of two runs at once, the one that marks the shift dispatches it.
            if (!$this->punches->markCompleted($roster->shift->id, $now)) {
                continue;
            }

            foreach (Completions::of($roster, $this->punches->ofShift($roster->shift->id), $now) as $event) {
                $this->events?->dispatch($event);
                $completed[] = $event;
            }
        }

        return $completed;
    }
}
