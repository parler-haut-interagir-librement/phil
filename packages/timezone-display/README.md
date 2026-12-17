# phil/timezone-display

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/timezone-display/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/timezone-display)

**Show each visitor a time in their own zone, the venue's beside it for an in-person event.**

phil/timezone-display is a plain PHP library, with two Stimulus controllers.

A game that starts at 7 PM in Toronto starts at 1 AM the next day in Paris. This library writes a time on the server in
the zone it knows — the account's, else the event's, else the site's — with its abbreviation, inside a `<time>` element
whose `datetime` is in UTC; a Stimulus controller then rewrites it in the browser's own zone with `Intl`, as Basecamp's
local_time does. No date library ships to the browser, and the zone is never guessed from an IP address.

For an event held at a venue, the venue's time is the one that counts: it stays, and the visitor's time is added
beside it only when it differs — "7:00 PM in Toronto, 1:00 AM for you". An online event is shown in the visitor's
zone alone.

An account without a zone is offered the browser's on its first visit. The browser fills it in the offer; it reaches
the server only in the form the visitor sends to accept, and a visitor who declines is not asked again.

## Status

| Part | State |
|---|---|
| `DisplayTimeZone`: the account's zone, else the event's, else the site's | Implemented |
| `LocalTimeFormatter`: a time, its zone's abbreviation and city, written with ICU, and its `<time>` attributes | Implemented |
| `EventTime` and `Attendance`: the venue's time first for an in-person event, the visitor's beside it when it differs | Implemented |
| `ReportedTimeZone` and `TimeZoneOffer`: the browser's zone read strictly, and saved only once accepted | Implemented |
| The `local-time` and `browser-time-zone` Stimulus controllers | Implemented |
| A Symfony bundle: Twig functions, the offer's form and the account's zone | In phil/timezone-display-bundle |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, and the controllers. |
| [Usage](doc/usage.md) | The zone shown, the `<time>` element, in-person events and the offer of the browser's zone. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests, its script tests and its fuzz target. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/timezone-display
```

```php
use Phil\TimezoneDisplay\{Attendance, DisplayTimeZone, EventTime, LocalTimeFormatter};

$zone = new DisplayTimeZone(new DateTimeZone('America/Toronto'))->resolve($account->timeZone(), $venueZone);
$start = new EventTime($game->startsAt(), $venueZone, Attendance::InPerson);

$time = new LocalTimeFormatter()->formatEvent($start, $zone, 'en_CA');
$time->shown->text;         // "Dec 11, 2026, 7:00 p.m.", in the venue's zone
$time->visitor?->text;      // "Dec 12, 2026, 1:00 a.m." for an account in Paris, null when its offset is the venue's
$time->attributes;          // the <time> element's datetime and controller attributes, to escape
```

## Requirements

PHP 8.5 or later, with the `intl` extension. The controllers need Stimulus 3.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
