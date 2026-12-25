# phil/carpool-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/carpool-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/carpool-bundle)

**Participants get to an event together: rides there and back with a ceiling on cost sharing, seats the driver gives,
a waiting list, no addresses shown.**

phil/carpool-bundle is a Symfony bundle for the people who go to the same event — a convention, a weekend of play, a
workshop. A driver offers a ride there, a ride back, or both at once; a passenger asks for seats; the driver accepts or
declines. A request reserves nothing: the seats are given when the driver accepts, and never twice.

It asks for little and shows less. Every participant reads the **neighbourhood** a ride leaves from; only the driver and
the passengers accepted read the **meeting point**. A passenger reads how many seats are taken, never by whom. No
address, no telephone number and no personal need is asked for: the driver ticks what the car offers, and members write
to each other through the messages of the site. Everything is deleted 14 days after the event, by the schedule that the
Flex recipe turns on.

The **costs are shared**: a ride costs its kilometres at a rate you choose, divided among everyone in the car, the
driver included. The seats never ask for more. The amounts are indicative; the bundle takes no payment.

Someone without a ride may join the **waiting list**. The team of the event reads it and proposes places; the person
answers first, then the driver. The drivers read how many people wait, never who. They leave the list when they want, and automatically once a driver accepts them.

## Status

| Part | State |
|---|---|
| Rides to and from an event, both offered at once, with the meeting point kept for the passengers accepted | Implemented and tested |
| Seats asked for, accepted, declined, given back, a refusal undone; one ride per person and direction | Implemented and tested |
| Costs shared up to a rate per kilometre for the whole car, the driver keeping a share | Implemented and tested |
| Waiting list, and places proposed by the team of the event | Implemented and tested |
| Search by neighbourhood, sorted by distance with a geocoder of `phil/geo` | Implemented and tested |
| Members who blocked each other kept apart, with `phil/user-blocks-bundle` | Implemented and tested |
| Notifications with `phil/notifications-bundle`, messages with `phil/conversation-bundle` | Implemented and tested |
| Purge after the event, by command, message or schedule | Implemented and tested |
| Export and erasure with `phil/privacy-bundle` | Implemented and tested |
| Pages without JavaScript, in English and French | Implemented and tested |
| The Flex recipe: the bundle, its configuration with the daily purge, its routes | Implemented and tested |
| The storage on MySQL 8.4 and PostgreSQL 17 | Implemented and tested |
| Parking, tolls and ferries added to the costs of a ride | Planned |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the tables, the routes and who gets in. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Rides](doc/rides.md) | Offering, asking, accepting, the costs, the search. |
| [The waiting list](doc/waiting-list.md) | Who is on it, who reads it, how a place is proposed. |
| [Privacy](doc/privacy.md) | Who reads what, the blocks, the purge, the export and the erasure. |
| [Extension points](doc/extension-points.md) | The ports, the events, the notifications, the templates. |
| [Testing](doc/testing.md) | The bundle's tests, and the servers its integration tests read. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```sh
composer require phil/carpool-bundle
```

The Flex recipe registers the bundle, writes `config/packages/phil_carpool.yaml` with the daily purge and mounts the
pages under `/carpool`. A [voter](doc/installation.md#who-gets-in) then says who takes part. The services are used
as below:

```php
use Phil\CarpoolBundle\Application\CarpoolEvents;
use Phil\CarpoolBundle\Application\Rides;
use Phil\CarpoolBundle\Application\Seats;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Domain\ValueObject\RideOffer;
use Phil\Money\Currency;
use Phil\Money\Money;

$zone = new DateTimeZone('America/Toronto');
$events->save('spring-2027', 'Spring Days 2027', 'Trois-Rivières', 'America/Toronto', new DateTimeImmutable('2027-04-10 09:00', $zone), new DateTimeImmutable('2027-04-11 18:00', $zone));

$ride = $rides->offer('spring-2027', $driverId, Direction::ToEvent, new RideOffer(
    new DateTimeImmutable('2027-04-10 06:30', $zone),
    new Area('Rosemont, Montréal'),
    'In front of the library, on the side of the park',
    seats: 3,
    kilometers: 140,
    contribution: Money::ofDecimal('10.00', Currency::of('CAD')),
));

[$request] = $seats->ask($ride->id, $passengerId);
$seats->accept($request->id, $driverId); // the passenger reads the meeting point from now on
```

## Requirements

PHP 8.5 or later with `ext-mbstring`, Symfony 8.2 or later, and Doctrine ORM 3.8 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
