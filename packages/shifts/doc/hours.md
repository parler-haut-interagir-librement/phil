# Hours, punches and completions

What a volunteer served is what a certificate of volunteer hours prints and what a reward reads. A shift counts its
minutes; when a coordinator records the times a volunteer clocked in and out, the minutes punched count instead. The
times come as a clock shows them, so two moments need care: the night shift that ends after midnight, and the hour
the clocks repeat in the fall.

## Local times: the repeated hour and the skipped one

`Hours\LocalTime::resolve()` turns a date and a time written `HH:MM` in a time zone into an instant in UTC. When the
clocks fall back — in Toronto on 2026-11-01, 1:00 to 2:00 is lived twice — a time of that hour names two instants, and
`Hours\Occurrence` picks one: `Earlier` (−04:00, the default) or `Later` (−05:00). When the clocks spring forward, the
skipped hour names no instant: such a time is refused rather than moved, since nobody clocked in at it.

```php
use Phil\Shifts\Hours\LocalTime;
use Phil\Shifts\Hours\Occurrence;

$toronto = new DateTimeZone('America/Toronto');

LocalTime::resolve('2026-11-01', '01:45', $toronto);                     // 05:45 UTC
LocalTime::resolve('2026-11-01', '01:45', $toronto, Occurrence::Later);  // 06:45 UTC
LocalTime::isRepeated('2026-11-01', '01:45', $toronto);                  // true
LocalTime::resolve('2026-03-08', '02:30', $toronto);                     // InvalidShift: skipped
```

`LocalTime::occurrenceOf()` tells which occurrence an instant is, and `LocalTime::format()` writes it with its offset —
`2026-11-01 01:45 -05:00` — so that a report shows which 1:45 was kept.

## Punches

A `Hours\Punch` is a stretch a volunteer served on a shift, from the instant they clocked in to the instant they
clocked out, both in UTC. Its minutes are those elapsed, so a stretch across the repeated hour counts it and one across
the skipped hour does not. It lasts 1 to 1,440 minutes; a shift may have several, around a break.

`Punch::at()` builds one from the times a clock showed:

- the time clocked in falls on the day nearest the shift's window: on a shift from 22:00 to 02:00, 00:45 is the
  morning after it started, and 21:45 the evening it started;
- the time clocked out falls on the first day after it, so 22:00 to 02:00 lasts 4 hours.

```php
use Phil\Shifts\Hours\Punch;

// A relay during the fall back: 1:15 before it, 1:45 after it, 90 minutes served.
$punch = Punch::at($relay, 'ada', $toronto, '01:15', '01:45', Occurrence::Earlier, Occurrence::Later);
$punch->minutes(); // 90

// The coordinator corrects the end to the first 1:45: 30 minutes.
Punch::at($relay, 'ada', $toronto, '01:15', '01:45')->minutes(); // 30
```

`Punch::covered()` counts the minutes a list of punches covers, each minute once: two punches clocked over each other
do not count twice.

## The report of hours

`Hours\HoursReport::of()` reads a volunteer's rosters and punches and gives the shifts they held whose window is over,
as `Hours\ReportLine`s in the order they start:

- `serviceDate`, the day the shift started in the report's time zone: the night shift from 22:00 to 02:00, and its
  punches after midnight, belong to the evening it started;
- `scheduledMinutes`, what the shift counts; `punchedMinutes`, what the punches cover, null without a punch;
- `servedMinutes`, the punched minutes when there are any, else the scheduled ones; `weightedMinutes`, those weighted
  by the shift's weight;
- `punches`, in the order they were clocked in.

The totals add the lines. The days `from` and `to`, both included, bound the report. A punch on a shift the volunteer
did not hold, or that is not over, is credited with nothing and listed in `unmatched`, for a coordinator to look at.

```php
use Phil\Shifts\Hours\HoursReport;

$report = HoursReport::of('ada', $rosters, $punches, $toronto, $now, '2026-11-01', '2026-11-30');
$report->servedMinutes;
$report->weightedMinutes;
```

`ServedHours` stays what an allocator reads: the minutes held and the minutes the shifts count, without punches.

## The completed shift

`Event\ShiftCompleted` says a volunteer served a shift to its end, with the minutes served — punched, else those the
shift counts — and those weighted: what `tilttek/points` reads to grant points. `Hours\Completions::of()` gives one for
each volunteer who held a place once the shift's window is over, and none before; whoever dispatches them remembers
which shifts were, so that each is dispatched once. phil/shifts-bundle does it with `phil:shifts:completions`.
