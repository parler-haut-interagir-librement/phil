# Reference

The namespaces below start with `Phil\EquipmentRentalBundle\`. What is not listed here is internal.

## Services of `phil/equipment-rental`

| Name | What it does |
|---|---|
| `RentalDesk` | Holds, books, confirms, moves and cancels |
| `RentalCounter` | Prepares, hands over and takes back |
| `RentalDeposits` | Holds, writes down, releases and settles |
| `RentalAvailability` | What is free, when, and the next free span |
| `EquipmentCatalog` | The equipment, the kits and the accessories |

## Services of the bundle

| Name | What it does |
|---|---|
| `Application\Contract\RentalDirectory` | The lists: by renter, by state, to settle, by name |
| `Application\HolderErasure` | Erases a person from their rentals |
| `Application\RentalRetention` | Removes the rentals kept long enough |
| `Integration\Reservation\RoomRentals` | Reserves and moves a room with its accessories |
| `Infrastructure\Dbal\RentalTables` | The names and the definitions of the tables, for a migration |

## Commands

| Name | What it does |
|---|---|
| `phil:equipment-rental:schema` | Shows, or creates with `--force`, the missing tables |
| `phil:equipment-rental:expire-holds` | Marks the holds past their time as expired |
| `phil:equipment-rental:forget` | Finishes the erasures that waited, and applies the retention |

## Twig functions

| Name | What it does |
|---|---|
| `phil_equipment_rental_timezone()` | The time zone of the counter |
| `phil_equipment_rental_renter()` | The name of a renter, or their identifier |
| `phil_equipment_rental_errors()` | The errors of a form, by the control each leads to |

## Routes

- `phil_equipment_rental_counter`
- `phil_equipment_rental_rentals`
- `phil_equipment_rental_new`
- `phil_equipment_rental_rental`
- `phil_equipment_rental_confirm`
- `phil_equipment_rental_cancel`
- `phil_equipment_rental_move`
- `phil_equipment_rental_deposit`
- `phil_equipment_rental_settle`
- `phil_equipment_rental_hand_over`
- `phil_equipment_rental_take_back`
- `phil_equipment_rental_equipments`
- `phil_equipment_rental_new_equipment`
- `phil_equipment_rental_equipment`
- `phil_equipment_rental_set_aside`
- `phil_equipment_rental_calendar`
- `phil_equipment_rental_kits`
- `phil_equipment_rental_new_kit`
- `phil_equipment_rental_kit`
- `phil_equipment_rental_mine`
