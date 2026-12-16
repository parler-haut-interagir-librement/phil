# Installation

```sh
composer require phil/lodging-bundle
```

The Flex recipe registers the bundle and writes `config/packages/phil_lodging.yaml`, its inventory and needs
commented. Without Flex, register the bundle in `config/bundles.php`:

```php
Phil\LodgingBundle\PhilLodgingBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with `ext-mbstring`, Symfony 8.2 or later and Doctrine DBAL 4.6 or later.

## The tables

The `doctrine` store, the default, keeps everything in three tables of the `default` connection, under the prefix
`phil_lodging_`:

| Table | One row per | Columns |
|---|---|---|
| `phil_lodging_event` | event open to lodging | `id`, `ends_on` |
| `phil_lodging_stay` | guest and event | `event`, `guest`, `arrival`, `departure`, `needs`, `roommates`, `preferences` |
| `phil_lodging_bed` | guest and event with a bed | `event`, `guest`, `room`, `bed`, `arrival`, `departure` |

Dates are kept as dates, without an hour. The needs are their codes joined by commas; the roommates and the preferred
rooms, lists in JSON. A stay and a bed are keyed by event and guest, and indexed by guest for the requests of
phil/privacy-bundle. On MySQL and MariaDB, identifiers take the `utf8mb4_bin` collation, so that `Guest-7` and
`guest-7` stay two guests.

With doctrine/orm installed, `LodgingSchemaListener` adds the tables to the schema the ORM generates for their
connection: `doctrine:migrations:diff` writes the migration that creates them. Without it, create them from
`LodgingTables::configure()`. The role of the application needs `SELECT`, `INSERT`, `UPDATE` and `DELETE` on the three
tables.

## The inventory of rooms

The rooms and their beds are the application's: implement `RoomInventory` and name the service in
`phil_lodging.inventory`. A room has an identifier, a label, its beds and the features it offers; a block lists the
rooms a hotel holds for the event until a release date.

```php
use Phil\LodgingBundle\Application\Contract\RoomInventory;
use Phil\LodgingBundle\Domain\BedKind;
use Phil\LodgingBundle\Domain\RoomFeature;
use Phil\LodgingBundle\Domain\ValueObject\Bed;
use Phil\LodgingBundle\Domain\ValueObject\Room;
use Phil\LodgingBundle\Domain\ValueObject\RoomBlock;

final readonly class CampRooms implements RoomInventory
{
    public function rooms(string $event): array
    {
        return [
            new Room('cabin-1', 'Cabin 1', [new Bed('low', BedKind::LowerBunk), new Bed('up', BedKind::UpperBunk)], [RoomFeature::GroundFloor]),
            new Room('hotel-12', 'Hotel, room 12', [new Bed('b1', BedKind::Double)], [RoomFeature::PrivateBathroom, RoomFeature::StepFree]),
        ];
    }

    public function blocks(string $event): array
    {
        return [new RoomBlock('hotel', ['hotel-12'], releaseOn: '2027-05-01')];
    }
}
```

The order of the rooms is the order the planner prefers them in when a guest named none.
