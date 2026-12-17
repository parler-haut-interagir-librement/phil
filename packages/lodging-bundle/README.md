# phil/lodging-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/lodging-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/lodging-bundle)

**Event lodging in Symfony: rooms and beds as reservation resources, mutual roommates placed by assignment, room
blocks released on their date, a reduced rooming list, and every stay purged after the event.**

phil/lodging-bundle lodges the guests of an event — a weekend of play, a retreat, a convention with a hotel block. A
guest's stay holds their nights, as dates without an hour, the needs they declared from a closed list, the guests they
would room with and the rooms they would rather have; nothing else, and only the needs the organiser chose to ask.
The rooms and their beds come from the application, which keeps them as its reservation resources or in its
configuration.

Each bed is a resource of `phil/reservation`: a guest is given a bed when it is free on each of their nights, so that
two guests follow each other in the same bed on different nights, and a double bed is shared only by guests who asked
each other. A plan gives a bed to every guest still without one with `phil/assignment`: guests who asked each other
room together, each room is chosen among those that meet the needs, the preferred first, and the guests who cannot
climb get the lower beds. A hotel takes back, from the release date of its block, the rooms nobody sleeps in.

What the lodging keeps is personal, and some of it sensitive. The hosts and the hotel see a reduced rooming list —
room, bed, guest, nights — and the lodging coordinator sees the needs each room must meet, never their reason, nor
who asked for whom. The stays and beds of an event are purged a set number of days after its last day, by command or
on a schedule, and phil/privacy-bundle exports and erases a guest's on request.

Every service holds no state between requests and runs in a worker.

## Status

| Part | State |
|---|---|
| `PhilLodgingBundle` and its configuration `phil_lodging` | Implemented and tested |
| Stays: nights without an hour, needs from a closed list, roommates and preferred rooms, the intake policy | Implemented and tested |
| Rooms, beds as reservation resources, a bed given by hand with every reason it is refused | Implemented and tested |
| The plan by `phil/assignment`: mutual roommates together, needs met, preferences followed, lower beds kept | Implemented and tested |
| Room blocks given back to the hotel from their release date | Implemented and tested |
| The reduced rooming list and the coordinator's list | Implemented and tested |
| The purge after each event, by message, schedule and the command `phil:lodging:purge` | Implemented and tested |
| The Doctrine DBAL store, its tables in the ORM schema, on SQLite, MySQL 8.4 and PostgreSQL 17 | Implemented and tested |
| Export and erasure of a guest's stays and beds through phil/privacy-bundle | Implemented and tested |
| Forms, Twig pages and an inventory read from phil/reservation-bundle | Planned |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the tables, the inventory of rooms. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Stays](doc/stays.md) | What a stay holds, the intake policy, nights without an hour. |
| [Beds](doc/beds.md) | Rooms and beds, a bed given by hand, the plan, room blocks. |
| [Privacy](doc/privacy.md) | The two views, the purge after the event, the export and the erasure. |
| [Extension points](doc/extension-points.md) | The services to replace, the message, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and how to test code that uses `Lodging`. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```sh
composer require phil/lodging-bundle
```

```php
// config/bundles.php
Phil\LodgingBundle\PhilLodgingBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_lodging.yaml
phil_lodging:
    inventory: App\Lodging\CampRooms   # a service implementing RoomInventory
    needs: [no_upper_bunk, step_free]
    purge:
        schedule: true
```

```php
use Phil\Assignment\Seed;
use Phil\LodgingBundle\Application\Lodging;
use Phil\LodgingBundle\Domain\LodgingNeed;
use Phil\LodgingBundle\Domain\ValueObject\Stay;
use Phil\LodgingBundle\Domain\ValueObject\StayDates;

$lodging->open('summer-weekend', endsOn: '2027-06-13');
$lodging->register(new Stay(
    'summer-weekend',
    'u-104',
    StayDates::of('2027-06-11', '2027-06-13'),
    needs: [LodgingNeed::NoUpperBunk],
    roommates: ['u-201'],
));

$plan = $lodging->plan('summer-weekend', Seed::random());   // keep $plan->seed to run it again
$lodging->roomingList('summer-weekend');                     // room, bed, guest, nights: for hosts and the hotel
```

## Requirements

PHP 8.5 or later with `ext-mbstring`, Symfony 8.2 or later and Doctrine DBAL 4.6 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
