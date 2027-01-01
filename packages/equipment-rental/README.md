# phil/equipment-rental

**Equipment rental on reservation resources, reading stockroom inventory to rent what is in stock.**

phil/equipment-rental rents what a stockroom holds: microphones by the dozen, projectors with their serial numbers, a
whole sound system as a kit. It says how many pieces are free for a span and when the quantity asked for will be. It
books several equipments all at once or not at all, hands them over, takes them back in part or whole, and keeps the
damaged ones in until they are repaired. The time to clean and check the equipment is held after each rental, and told
apart from the days billed.

The projector of a room can be booked with the room: the accessories follow its reservation when it moves or is
cancelled. A deposit is held through the application's payment provider, then pays the late fee and the damages.

It is a plain PHP library on top of [phil/reservation](https://github.com/parler-haut-interagir-librement/reservation),
which compares the bookings, and [phil/stockroom](https://github.com/parler-haut-interagir-librement/stockroom), which
keeps the pieces and the journal of their movements. Its stores are ports, with adapters in memory; in a Symfony
application,
[phil/equipment-rental-bundle](https://github.com/parler-haut-interagir-librement/equipment-rental-bundle)
keeps them in the database and adds the pages of the counter.

## Status

| Part | State |
|---|---|
| `Equipment`, `Kit`, `Accessory`, `EquipmentCatalog`: what is offered | Implemented and tested |
| `RentalAvailability`: quantities, the next span, occupations, the calendar day by day | Implemented and tested |
| `RentalDesk`: holds, bookings, changes, extensions, accessories of a reservation | Implemented and tested |
| `RentalCounter`: preparation, handover, returns, breakages and losses | Implemented and tested |
| `RentalDeposits`: deposit, late fee, damages | Implemented and tested |
| The ports and their adapters in memory | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, wiring the services. |
| [Equipment](doc/equipment.md) | Equipments, kits, accessories, and how many pieces are offered. |
| [Renting](doc/renting.md) | Availability, holds, bookings, changes, accessories of a room. |
| [The counter](doc/counter.md) | Preparing, handing over, taking back, breakages, losses, overdue rentals. |
| [Deposits and fees](doc/deposits.md) | Holding a deposit, late fees, damages, settling. |
| [Extension points](doc/extension-points.md) | The ports an application implements, the events, and when they are stable. |
| [Testing](doc/testing.md) | The package's tests, and testing an application that uses it. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/equipment-rental
```

The example also takes `symfony/clock`, for a clock that stands still; any PSR-20 clock does.

```php
use Phil\EquipmentRental\Equipment;
use Phil\EquipmentRental\EquipmentCatalog;
use Phil\EquipmentRental\Memory\{InMemoryAccessories, InMemoryEquipments, InMemoryKits, InMemoryRentals};
use Phil\EquipmentRental\RentalAvailability;
use Phil\EquipmentRental\RentalCounter;
use Phil\EquipmentRental\RentalDesk;
use Phil\EquipmentRental\RentalShop;
use Phil\EquipmentRental\Selection;
use Phil\Reservation\Interval;
use Phil\Stockroom\Memory\{InMemoryBalances, InMemoryContainers, InMemoryItems, InMemoryJournal};
use Phil\Stockroom\Stockroom;
use Symfony\Component\Clock\MockClock;

$zone = new DateTimeZone('America/Toronto');
$clock = new MockClock('2027-03-01 10:00', $zone);
$stockroom = new Stockroom(new InMemoryContainers(), new InMemoryItems(), new InMemoryBalances(), new InMemoryJournal(), $clock);
$stockroom->addContainer('Shelf A', id: 'shelf-a');
$stockroom->addItem('MIC', 'Microphone', home: 'shelf-a', id: 'mic');
$stockroom->receive('mic', 'shelf-a', 4);

$shop = new RentalShop($zone);
[$equipments, $accessories, $rentals] = [new InMemoryEquipments(), new InMemoryAccessories(), new InMemoryRentals()];
$catalog = new EquipmentCatalog($equipments, new InMemoryKits(), $accessories, $rentals, $stockroom);
$availability = new RentalAvailability($shop, $equipments, $rentals, $stockroom, $clock);
$desk = new RentalDesk($shop, $equipments, $accessories, $rentals, $availability, $clock);
$counter = new RentalCounter($equipments, $rentals, $availability, $stockroom, $clock);

// Two hours to check the microphones after each rental.
$catalog->save(new Equipment('microphones', 'Microphone', ['mic'], turnaroundMinutes: 120));

$evening = new Interval(new DateTimeImmutable('2027-03-05 18:00', $zone), new DateTimeImmutable('2027-03-05 22:00', $zone));
$desk->book(Selection::of('microphones', 2), $evening, 'account-7');

$answer = $availability->answer('microphones', $evening, 3);
$answer->free;        // 2
$answer->next->start; // 2027-03-06 00:00: the rental ends at 22:00, the turnaround at midnight
```

## Requirements

PHP 8.5 or later with `ext-intl` and `ext-mbstring`, which `phil/money` and `phil/stockroom` need, `psr/clock`,
`psr/event-dispatcher`, `symfony/service-contracts` and `symfony/uid`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See
[LICENSE](LICENSE).
