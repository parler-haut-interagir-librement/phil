# Hours and completed shifts

`Application\Hours` records the punches of the volunteers, gives a volunteer's report of hours and dispatches the
`ShiftCompleted` events, on phil/shifts' `Hours` types ([the library's page](../../shifts/doc/hours.md)). The times are
those of the clock in `time_zone`.

## Recording a punch

A coordinator records the times a volunteer clocked in and out, once the punch ended, for a volunteer who held a place:

```php
use Phil\Shifts\Hours\Occurrence;

// The night desk, 22:00 to 02:00: the second stretch, after midnight, belongs to the same shift.
$hours->punch('night-desk', 'ada', '22:00', '00:15', $coordinator);
$hours->punch('night-desk', 'ada', '00:45', '02:00', $coordinator);

// A relay during the fall back: 1:15 before it, 1:45 after it.
$hours->punch('relay', 'bob', '01:15', '01:45', $coordinator, Occurrence::Earlier, Occurrence::Later);
```

The punch is refused with `shifts.unknown_shift`, with `shift.not_on_roster` for a volunteer who held no place, with
`shifts.not_started` before the time clocked out, and with an `InvalidShift` for a time in the hour skipped when the
clocks spring forward. A punch recorded twice is kept once — `punch()` returns null the second time —, and `forget()`
deletes one recorded by mistake, by the instant clocked in. The coordinator who recorded each is kept.

The bundle has no page to record them yet: an application calls the service from its own screen or command.

## The report

`report($volunteer, $from, $to)` gives the volunteer's `HoursReport`: the shifts they held whose window is over, by the
day each started in `time_zone`, with the minutes scheduled, punched, served and weighted, and the totals. A shift
without punches counts its own minutes. The punches on a shift the volunteer did not hold are listed in `unmatched`.

## Completed shifts

Run the command regularly — every quarter of an hour, or once a day:

```shell
php bin/console phil:shifts:completions
```

For each shift ended since the last run, it dispatches a `ShiftCompleted` for each volunteer who held a place, with the
minutes served and weighted, once: the table `phil_shifts_completions` remembers the shifts done, and of two runs at
once, the one that marks a shift dispatches it. It looks back 30 days, so that the first run after an install does not
reward a past season, and takes 200 shifts a run. A punch recorded after the event changes the report, not the event
dispatched.

A listener of the application, or of Tilttek, grants what the hours earn:

```php
#[AsEventListener]
final readonly class GrantPoints
{
    public function __invoke(ShiftCompleted $completed): void
    {
        // $completed->volunteerId served $completed->weightedMinutes on $completed->shiftId.
    }
}
```

## A volunteer's data

The export of phil/privacy-bundle holds the volunteer's punches — shift, clocked in, clocked out, minutes —; the
erasure deletes them, with the table `phil_shifts_punches` in its report.
