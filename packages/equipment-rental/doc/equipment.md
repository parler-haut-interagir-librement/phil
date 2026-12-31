# Equipment

## An equipment and its items

An equipment is what the shop offers under one name. It is made of items of the stockroom that replace one another:

```php
use Phil\EquipmentRental\Equipment;

$catalog->save(new Equipment('chairs', 'Folding chair', ['chair']));
$catalog->save(new Equipment(
    'projectors',
    'Projector',
    ['projector-1', 'projector-2', 'projector-3'],
    preparationMinutes: 30,
    turnaroundMinutes: 1440,
));
```

`chair` is an item counted as a quantity: forty chairs, none told from another. The three projectors are units, each
with its label. A renter asks for one projector; the counter chooses which when it leaves.

An item belongs to one equipment: `EquipmentCatalog::save()` refuses an item that another equipment has, or that the
stockroom does not know. A piece offered twice would be rented twice.

`save()` replaces the equipment whole, its pieces set aside included. To change one already offered, use `change()`: it
reads the equipment again once it is locked, so that a piece damaged in the meantime stays set aside.

```php
$catalog->change('chairs', static fn (Equipment $current): Equipment => new Equipment(
    $current->id,
    'Folding chair, black',
    $current->items,
    setAside: $current->setAside,
));
```

## Preparation and turnaround

`preparationMinutes` and `turnaroundMinutes` are held before and after each rental: loading, transport, cleaning, a
check. They add up between two rentals, as the buffers of `phil/reservation` do. Each lasts 30 days at most. They are
never billed: see [Renting](renting.md#the-calendar).

## How many pieces are offered

| Pieces | Offered |
|---|---|
| In the containers of the stockroom | Yes |
| Out with one of the shop's rentals | Yes, after they come back: they count, and the rental holds them |
| At an event, or lent to someone else | No |
| Of an item that needs a repair, or is retired | No |
| Set aside | No |

The count is the one of today, for every date. After a loss, a rental made for next month may lack a piece: the
[calendar](renting.md#the-calendar) shows it as `missing`.

Pieces set aside stay in the stockroom and are not offered: spares, or pieces to repair. When pieces counted as a
quantity come back damaged, the counter sets them aside by itself.

```php
$catalog->setAside('chairs', 2);  // two spare chairs
$catalog->repaired('chairs');     // one is offered again
```

A unit is marked instead in the stockroom, as `ItemCondition::NeedsRepair`; once repaired,
`$stockroom->setCondition('projector-2', ItemCondition::Usable)` offers it again.

## Kits

```php
use Phil\EquipmentRental\Kit;
use Phil\EquipmentRental\RentalLine;
use Phil\EquipmentRental\Selection;

$catalog->saveKit(new Kit('sound-system', 'Sound system', [
    new RentalLine('speakers', 2),
    new RentalLine('stands', 2),
    new RentalLine('cables', 4),
]));

$selection = Selection::ofKit($catalog->kit('sound-system'))->with(Selection::of('microphones', 3));
```

A kit has no stock of its own. Its parts are the shop's equipments: a pair of speakers rented alone is missing from it.
A rental keeps what the kit was made of when it was booked, not the kit.

## Accessories

An accessory is an equipment booked with something reserved elsewhere: the projector of a room, the box of a game table.

```php
use Phil\EquipmentRental\Accessory;

$catalog->attach($room->id, [
    new Accessory('projectors'),
    new Accessory('microphones', 2, required: false),
]);
```

A required accessory is booked with the room each time; the others are offered as a choice. See
[Renting](renting.md#the-accessories-of-a-room).
