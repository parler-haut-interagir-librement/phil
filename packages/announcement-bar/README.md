# phil/announcement-bar

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/announcement-bar/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/announcement-bar)

**Show visitors the one announcement that matters to them, at the right time and on the right pages, and let them
close it until it changes.**

phil/announcement-bar is a plain PHP library for the bar across the top of a site: "Doors open at 9 on Saturday",
"Payments are down, we are on it", "Members: the new schedule is out". Editors write announcements with a period, a
level and an audience; on each page, the library picks the one announcement the visitor should see, and remembers
the ones they closed. The application stores the announcements, renders the bar and keeps the visitor's dismissals.

- **One announcement at a time**: the most pressing level first — urgent, then warning, then news —, and within a
  level the order the editors set by placing each announcement before or after another. No carousel.
- **Dated**: shown from a start, included, to an end, excluded; `nextChange()` gives the next instant the bar may
  change, for a page cached with it to expire then.
- **Targeted**: signed-in visitors or guests, the holders of some roles, the pages under some paths and not under
  others, the visitors reading in some languages.
- **Closed until it changes**: a dismissal is kept under the announcement's identifier and a fingerprint of its text,
  link and level, so an edited announcement shows again. An announcement that must stay in view, such as an outage
  notice, is not dismissible.
- **Dismissals without tracking**: a short text of at most 50 keys, for a functional cookie, the browser's storage or
  the member's settings, read back within a size limit and never failing on a damaged value.
- **Accessible**: each level gives the ARIA role of the bar, `alert` for an urgent announcement only, `region` for
  the others.
- **Safe text and links**: one line of plain text without control or bidirectional override characters; a link goes
  to a path of the site or to an `http` or `https` address, never to `javascript:`.
- **Worker-safe**: nothing is kept outside the values the application passes, so one long-running worker serves any
  number of sites.

## Status

| Part | State |
|---|---|
| Announcements, links, levels and periods | Implemented and tested |
| Audiences: sign-in, roles, paths, languages | Implemented and tested |
| The board: order by before and after, selection, next change | Implemented and tested |
| Dismissals and their stored text | Implemented and tested, fuzzed |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, a first bar. |
| [Announcements](doc/announcements.md) | The message, the link, the level, the period and the fingerprint. |
| [Audiences](doc/audiences.md) | Who sees an announcement: sign-in, roles, paths and languages. |
| [The board](doc/board.md) | The editors' order, which announcement is shown, and caching. |
| [Dismissals](doc/dismissals.md) | Closing an announcement, the stored text and where to keep it. |
| [Rendering](doc/rendering.md) | Markup, roles and layout for an accessible bar. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and what is stable. |
| [Testing](doc/testing.md) | The tests, the fuzz target and the benchmark. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/announcement-bar
```

```php
use Phil\AnnouncementBar\Announcement;
use Phil\AnnouncementBar\AnnouncementLink;
use Phil\AnnouncementBar\Board;
use Phil\AnnouncementBar\Dismissals;
use Phil\AnnouncementBar\Level;
use Phil\AnnouncementBar\Visitor;

$board = new Board([
    new Announcement('doors', 'Doors open at 9 on Saturday.', link: new AnnouncementLink('/schedule', 'See the schedule')),
    new Announcement('outage', 'Payments are down; we are on it.', Level::Urgent, dismissible: false),
]);

$visitor = new Visitor(
    $request->getPathInfo(),
    signedIn: null !== $user,
    roles: $user?->getRoles() ?? [],
    locale: $request->getLocale(),
    dismissals: Dismissals::fromString($request->cookies->getString('announcements')),
);

$announcement = $board->select($visitor, $clock->now());   // the outage: urgent comes first
```

## Requirements

PHP 8.5 or later with `ext-mbstring`, and `phil/url`, which reads the absolute addresses of links.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
