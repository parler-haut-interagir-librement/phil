# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `RentalShop` | How the shop rents: its time zone, its counter hours, its rules, its holds, the days billed |
| `DayCount` | How the days billed are counted: days of the calendar, or 24 hours started |
| `EquipmentCatalog` | Adds the equipments, the kits and the accessories; sets pieces aside |
| `RentalAvailability` | What is free, the next span, the occupations and the calendar |
| `RentalDesk` | Holds, books, confirms, changes, cancels and forgets rentals; books the accessories of a reservation |
| `RentalCounter` | Prepares, hands over, takes back, writes off, lists the overdue rentals |
| `RentalDeposits` | Holds, releases and settles the deposits |
| `Equipment` | Items of the stockroom offered under one name, with their terms |
| `Kit` | Equipments rented together |
| `Accessory` | An equipment that goes with a resource reserved elsewhere |
| `LateFee` | What a late piece costs |
| `RentalLine`, `Selection` | So many pieces of an equipment; what someone wants to rent |
| `Rental` | A rental: its span, its lines, its pieces, its state |
| `RentedLine` | A line of a rental with the terms it was booked at |
| `RentalStatus` | Held, confirmed, out, returned, cancelled or expired |
| `PickedPiece`, `HandedPiece` | A piece chosen at the counter; a piece that left |
| `CountedPiece`, `ReturnedPiece` | A piece counted at the return; a piece that ended its rental |
| `PieceCondition` | Good, damaged or lost |
| `Evidence` | A note and photos of a piece |
| `Settlement` | What a returned rental costs, and what its deposit pays |
| `RentalDecision`, `RentalRefusal` | Whether a rental can be booked, and each reason it cannot |
| `QuantityAnswer` | The pieces free and the next span for a quantity |
| `Occupation`, `OccupationKind` | A span when pieces are not free, and why |
| `EquipmentDay` | An equipment on one day of the calendar |
| `PreparationLine` | What to gather for a rental, and where |
| `Rule\CounterHours` | A rental starts and ends while the counter is open |
| `Contract\Equipments`, `Contract\Kits`, `Contract\Accessories`, `Contract\Rentals` | The ports of the stores |
| `Contract\DepositHolder` | The port of the payment provider |
| `Memory\InMemoryEquipments`, `Memory\InMemoryKits`, `Memory\InMemoryAccessories`, `Memory\InMemoryRentals` | The stores in memory, reset between requests |
| `Event\RentalHeld`, `Event\RentalConfirmed`, `Event\RentalExpired` | A hold, a booking, a hold past its time |
| `Event\RentalRescheduled`, `Event\RentalCancelled` | A change, a cancellation |
| `Event\RentalHandedOver`, `Event\PiecesReturned`, `Event\RentalSettled` | A handover, a return, a settlement |
| `Exception\RentalException` | Every exception the library throws of its own |
| `Exception\InvalidRental` | A value or a change it does not take |
| `Exception\UnknownRental` | A rental, an equipment, a kit or an item that does not exist |
| `Exception\RentalRefused` | A rental that cannot be booked, with its decision |

A movement the stockroom refuses — a container that does not exist, pieces the application moved by itself — throws the
exceptions of `Phil\Stockroom\Exception`.
