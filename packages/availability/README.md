# phil/availability

**Absences with forwarding to another resource, date exceptions and holidays imported from an ICS URL.**

phil/availability tells when a person, a room or a piece of equipment takes no booking, and who takes its place. An
absence has a span, a reason, a note for visitors and another for the team, and may forward the bookings asked for
meanwhile to another resource. A new absence names the bookings already accepted that it overlaps. A day can have hours
of its own, and holidays close a resource, computed by an almanac or read again each day from a published calendar.

It is a plain PHP library on top of [phil/reservation](https://github.com/parler-haut-interagir-librement/reservation),
which decides whether a booking fits. It stores nothing: the application keeps the absences and the feeds.

## Status

| Part | State |
|---|---|
| `Absence`, `Forwarder`, `OverlapAlert`: absences, forwarding, alerts | Implemented and tested |
| `ResourceAvailability`, `DateException`: the hours of a resource | Implemented and tested |
| `HolidayCalendar`, `AlmanacHolidays`: holidays, computed or given | Implemented and tested |
| `FeedRefresher`, `HolidayExpander`: feeds read each day, the last holidays kept | Implemented and tested |
| Reading an iCalendar address | Implemented and tested, with `phil/calendar-import`: [Holidays](doc/holidays.md#reading-an-icalendar-address) |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Absences](doc/absences.md) | Reasons, notes, forwarding, alerts, what a visitor reads. |
| [Hours](doc/hours.md) | The hours of a resource: holidays, days with hours of their own, absences. |
| [Holidays](doc/holidays.md) | From an almanac or a feed, the daily refresh, the holidays worked. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests, and testing an application. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/availability
```

```php
use Phil\Availability\Absence;
use Phil\Availability\AbsenceList;
use Phil\Availability\AbsenceReason;
use Phil\Availability\CalendarDays;
use Phil\Availability\Forwarder;
use Phil\Reservation\Interval;

$zone = new DateTimeZone('America/Toronto');
$absences = new AbsenceList(new Absence(
    'a-1',
    'ana',
    CalendarDays::interval('2027-03-01', '2027-03-05', $zone),
    AbsenceReason::Vacation,
    publicNote: 'Back on March 8. Ben answers meanwhile.',
    forwardTo: 'ben',
));
$tuesday = new Interval(new DateTimeImmutable('2027-03-02 10:00', $zone), new DateTimeImmutable('2027-03-02 11:00', $zone));

$answer = new Forwarder($absences)->answer('ana', $tuesday);

$answer->takenBy;                  // 'ben'
$answer->forVisitors()[0]->note;   // 'Back on March 8. Ben answers meanwhile.'
$answer->forVisitors()[0]->reason; // null: the reason stays with the team unless `showsReason` is true
```

## Requirements

PHP 8.5 or later with `ext-mbstring`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
