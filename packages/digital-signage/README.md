# phil/digital-signage

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/digital-signage/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/digital-signage)

**Event screens as full-screen web pages: now and next by room from a frab schedule, shifts on duty and to fill,
announcements, live by Mercure, offline.**

phil/digital-signage is a plain PHP library.

A screen of the event — in the hall, at the door of a room, at the volunteers' desk — is a web page in a browser in
kiosk mode, installed through phil/pwa-bundle: no native player to maintain, no fleet of devices to manage. Each screen
lists its zones and draws them in that order: the clock, what each room holds now and next, the posts under way with
the volunteers on duty, the posts that lack volunteers, and the announcements.

The programme comes from the schedule the event already exports in the frab format, as `schedule.xml` or
`schedule.json`: rooms, talks, times and speakers, read within bounds, a schedule from another system being refused
whole when a value is missing or out of bounds. The coverage of the shifts comes from the rosters of phil/shifts, or
from the application's own records: the places of each post, those filled, and whether it is critical, so that a
critical post that still lacks volunteers comes first. A volunteer's name appears only when the application says it
may; their place counts as filled either way.

Announcements are short messages shown between their start and their end, on the screens they name or on all of them.
An urgent one takes over every screen it targets, whatever its zones: an evacuation, a room change.

A screen changes when something it shows changes. The page asks again when its snapshot is due — the next talk to
start or end, the next post to start, the next announcement — and at least every five minutes; a Mercure update tells
it at once when the application changes a post or an announcement. The update carries only a version: the page
reloads itself over HTTP, so no volunteer's name travels through the hub. When the network falls, the service worker
answers with the last page, the clock keeps ticking, and the screen says when it was last updated.

A screen frozen or turned off is noticed without anybody walking past it: the application keeps when each one last
asked for its page, and the team is told when one stops asking.

## Status

| Part | State |
|---|---|
| The frab schedule, XML and JSON, read within bounds; its fuzz target | Implemented and tested |
| Now and next by room | Implemented and tested |
| Posts under way, posts to fill, critical first, within a look-ahead window | Implemented and tested |
| Rosters of phil/shifts read as posts, names by consent | Implemented and tested |
| Announcements by screen and time, the urgent ones taking over | Implemented and tested |
| Screens and their zones, snapshots with their version and refresh time | Implemented and tested |
| The page of a screen, every text escaped and translated by the application | Implemented and tested |
| The Stimulus controller: reload when due or told, clock, offline notice | Implemented and tested |
| Updates through Mercure, sent only when a screen's version changed | Implemented and tested |
| The last request of each screen, and an alert when one goes silent | Implemented and tested |
| The screens' pages in the precache list of phil/pwa-bundle | Implemented and tested |
| Routes, the full-screen layout and the stylesheet | The application's |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the controller and the service worker's rule. |
| [Usage](doc/usage.md) | The schedule, the posts, the announcements, a screen, its page, its updates and its watch. |
| [Extension points](doc/extension-points.md) | The sources the application implements, and when they are stable. |
| [Testing](doc/testing.md) | The package's PHP and JavaScript tests and its fuzz target. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/digital-signage
```

```php
use Phil\DigitalSignage\Rendering\ScreenPage;
use Phil\DigitalSignage\Screen\Screen;
use Phil\DigitalSignage\Screen\ScreenComposer;
use Phil\DigitalSignage\Screen\Zone;

$screen = new Screen('hall', 'Hall', [Zone::Clock, Zone::Programme, Zone::Announcements], [], 'America/Toronto');
$composer = new ScreenComposer($clock, $programmes, $posts, $announcements);

echo new ScreenPage()->render($composer->compose($screen));
```

## Requirements

PHP 8.5 or later, with dom, libxml and mbstring; phil/pwa-bundle; an implementation of psr/clock. phil/shifts to read
its rosters, symfony/mercure to send updates.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
