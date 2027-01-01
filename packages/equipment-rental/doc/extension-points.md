# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

## The stores

An application that keeps its rentals implements the ports of `Phil\EquipmentRental\Contract` on its database.
`phil/equipment-rental-bundle` does it with Doctrine DBAL; another store follows this:

| Port | Holds | Notes |
|---|---|---|
| `Equipments` | The equipments and their items | `ofItem()` finds the equipment of an item: a unique index on the item keeps it alone |
| `Kits` | The kits and their parts | |
| `Accessories` | The accessories of each resource | `save()` replaces the list |
| `Rentals` | The rentals, their lines and their pieces | Its lock is what prevents a double rental: see below |

Every value of `Rental` is public, and its constructor takes them all back. The adapters in memory, under
`Phil\EquipmentRental\Memory`, show each contract.

### `Rentals::occupying()`

It gives every rental out, whatever its dates, and those held, confirmed or returned that meet the span. A rental left
out is a piece rented twice; one given in excess changes nothing. The time of a rental goes from the earlier of its
start and its handover to the later of its end and its last return.

### `Rentals::exclusively()`

It runs the work in a transaction that first locks the rows of the equipments named, in the order given, so that two
requests on the same equipment run one after the other and never wait on each other in turn. The stores of the
stockroom write in the same transaction, on the same connection: a piece handed over without its rental, or the
reverse, would be offered twice. With `phil/stockroom-bundle`, open the transaction and call
`StockroomTransactions::run()` inside it with the items of these equipments, since other movements of the same items may
be running. It locks 500 items at most, and refuses more.

When the work throws, everything it wrote is undone. An adapter that keeps the objects it read, as the entity manager
of Doctrine does, reads them again from the database once the lock is taken.

## The deposit

`DepositHolder` holds, charges and releases a deposit with a payment provider. Each call may come again after a
failure: give the provider an idempotency key. Keep the provider's reference only, never a card number. A reference
written down by `RentalDeposits::record()` comes back to the same port: when nothing is to be charged through a
provider, `charge()` and `release()` do nothing.

## The rules and the hours

`RentalShop` takes any `Phil\Reservation\Contract\Rule` and any `Phil\Reservation\Contract\Availability` for the hours
of the counter. A rule reads the span and the moment it is asked for. The request tells it neither who rents nor which
equipments, and its quantity says nothing of the rental: a quota for each renter, or a role, is for the application to
check before it calls `RentalDesk`.

## The events

Each goes out through the PSR-14 dispatcher once the change is saved, with the identifier of the rental and the
reference it goes with:

| Event | When |
|---|---|
| `RentalHeld`, `RentalConfirmed`, `RentalExpired` | A hold, a booking, a hold past its time |
| `RentalRescheduled`, `RentalCancelled` | A change, a cancellation |
| `RentalHandedOver` | The pieces left |
| `PiecesReturned` | Pieces came back or were written off; `complete` when none is left |
| `RentalSettled` | The deposit was charged or released |
