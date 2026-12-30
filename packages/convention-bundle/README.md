# phil/convention-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/convention-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/convention-bundle)

**A convention programme on the calendar bundle: rooms and their tables, slots, sessions with seats per table, sign-ups
of players and game masters, waiting lists, and conflicts of rooms and people.**

phil/convention-bundle is a Symfony bundle for the programme of a gaming convention, a festival or a day of games.

A **room** holds so many **tables** and may stand at a venue of `phil/calendar-bundle`. A **slot** is a span of time:
*Saturday morning*, 9 h to 13 h. A **session** is a game run in a slot, in a room, at one or more tables of the same
number of seats: a table plays from its minimum of players and takes up to its maximum.

People **sign up** to play or to run a table. A player who asks for no table is seated at the table with the fewest
players, so that the tables reach their minimum together; a full session puts them on its **waiting list**, served in
the order people signed up when a seat frees up. A game master takes the table asked for, or the first that has none,
and no seat.

The tables of a room and each person are resources of `phil/reservation`: a session that needs more tables than the
room has free in its slot — those of overlapping slots counted — is refused, and so is a sign-up that would seat
someone twice at the same time. The refusal names the sessions it clashes with.

Each session can be **published** to the calendar as an event of its slot, at its room's venue, with as many places
as its tables have seats: the calendar's views, iCalendar feeds and personal calendars then show it.

A session may have a **fee**: with `phil/commerce-bundle`, its seats are sold, the buyer is signed up once the order is
paid, and a refund gives the seat up. A programme from **Tabletop.Events** is imported without overwriting what the
organisers changed, and the whole programme is exported as a **frab** schedule, which schedule apps, volunteer rosters
and signage read. A game master who withdraws leaves the table open, and the application warns its players.

## Status

| Part | State |
|---|---|
| `PhilConventionBundle` and its configuration `phil_convention` | Implemented and tested |
| Rooms and tables, slots, sessions with seats per table and a language | Implemented and tested |
| Sign-ups to play or to run a table, the table asked for, waiting lists, seats freed and given in order | Implemented and tested |
| Conflicts of rooms and of people, found by `phil/reservation` | Implemented and tested |
| Sign-ups and scheduling under locks of `symfony/lock`, so that two people never take the last seat | Implemented and tested |
| The programme in Doctrine DBAL (five tables, added to the ORM's schema) or in memory | Implemented and tested |
| Sessions published to `phil/calendar-bundle`, updated, unpublished, marked cancelled | Implemented and tested |
| Paid sessions: seats sold through `phil/commerce-bundle`, buyers signed up, seats given up at a refund, seats released told | Implemented and tested |
| A game master who withdraws: the table kept, its players told | Implemented and tested |
| Programmes imported from Tabletop.Events and merged without overwriting | Implemented and tested |
| The frab export, `schedule.xml` and its JSON form | Implemented and tested |
| The Warhorn importer (private, once Warhorn agrees), versioned programme drafts, forms and pages | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the tables. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [The programme](doc/programme.md) | Rooms, slots, sessions, sign-ups, waiting lists, conflicts, the calendar, paid sessions, imports and the frab export. |
| [Extension points](doc/extension-points.md) | The services to replace, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |
| [Upgrade](UPGRADE.md) | What changes from one minor version to the next, and what to do. |

## Quick start

```php
// config/bundles.php
Phil\CalendarBundle\PhilCalendarBundle::class => ['all' => true],
Phil\ConventionBundle\PhilConventionBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_convention.yaml
phil_convention:
    calendar:
        tags: ['Convention']
```

```php
$hall = $programme->addRoom('Main hall', 12);
$morning = $programme->addSlot('Saturday morning', new DateTimeImmutable('2027-05-01 09:00'), new DateTimeImmutable('2027-05-01 13:00'));
$session = $programme->schedule('Dungeon crawl', $morning->id, $hall->id, tables: 2, minSeats: 3, maxSeats: 5);

$programme->signUp($session->id, 'member:17', Role::GameMaster);
$programme->signUp($session->id, 'member:42');
$programmeCalendar->publish($session->id);
```

## Requirements

PHP 8.5 or later, and Symfony 8.2 or later with Doctrine DBAL 4, `phil/calendar-bundle` and `phil/reservation`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
