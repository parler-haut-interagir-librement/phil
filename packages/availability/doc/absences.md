# Absences

An `Absence` is a span when a person or a resource takes no booking, whatever its capacity. There is no partial absence:
to close two tables of eight, make each table a resource.

```php
use Phil\Availability\Absence;
use Phil\Availability\AbsenceReason;
use Phil\Availability\CalendarDays;

$absence = new Absence(
    'a-1',
    'ana',
    CalendarDays::interval('2027-03-01', '2027-03-05', new DateTimeZone('America/Toronto')),
    AbsenceReason::Sickness,
    publicNote: 'Back on March 8. Ben answers meanwhile.',
    privateNote: 'Move the Thursday workshop.',
    forwardTo: 'ben',
);
```

`CalendarDays::interval()` goes from the midnight of the first day to the end of the last. For a few hours, give a
`Phil\Reservation\Interval`. Identifiers are 1 to 255 bytes; notes are plain text of 1 to 1000 characters, to escape
where they are shown.

## What a visitor reads

`forVisitors()` gives a `PublicAbsence`: the span, the public note, and the reason only when `showsReason` is true. The
private note is never in it. A reason can be about someone's health: leave `showsReason` at false unless the person
chose to show it.

The values of `AbsenceReason` are stable: `unspecified`, `vacation`, `travel`, `sickness`, `leave`, `training`,
`maintenance` and `other`. The library writes no message: the application translates them.

An absence is personal data, and its reason may be about health. The library keeps nothing: when a person asks for
their data or its erasure, the application exports or erases their absences, and takes them out of the `forwardTo` of
others.

## Forwarding

`Forwarder::answer()` says who takes a booking asked of a resource:

```php
use Phil\Availability\AbsenceList;
use Phil\Availability\Forwarder;

$answer = new Forwarder(new AbsenceList($absence))->answer('ana', $asked);

$answer->isAbsent();    // whether ana is away at some moment of the span
$answer->takenBy;       // 'ben', 'ana' when she is there, null when nobody takes it
$answer->forVisitors(); // the absences of ana, as a visitor reads them
```

- An absence that overlaps the span by a minute forwards it whole.
- When the resource forwarded to is away too, its own absence is followed, up to 10 resources. A chain that comes back
  to a resource already asked leads to nobody.
- Of several absences that overlap the span, the first that forwards is followed.
- Only absences are read. Check the resource found with its own `Bookable`, for its hours, its rules and its bookings.

`absences` and `path` are for the team: they hold private notes, and tell who else is away.

The absences come from the `AbsenceBook` port. `AbsenceList` holds them in memory; an application that keeps them in a
database implements the port with a query on the resource and the two bounds.

## Bookings already accepted

An absence cancels nothing. `OverlapAlert` names the accepted bookings it overlaps, so that someone moves, forwards or
cancels them:

```php
use Phil\Availability\OverlapAlert;

$alert = OverlapAlert::of($absence, $acceptedBookings);

if (null !== $alert) {
    $alert->bookingIds(); // by start
}
```

Pass the accepted bookings of the resource over the absence. When an absence changes, pass the former one as `before`:
only the bookings it did not overlap yet are named.

```php
$alert = OverlapAlert::of($longer, $acceptedBookings, before: $absence);
```
