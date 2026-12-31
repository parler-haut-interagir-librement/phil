# Storage

Nine tables, on the connection of `phil/stockroom-bundle`: `equipment`, `equipment_item`, `kit`, `kit_part`,
`accessory`, `rental`, `rental_line`, `handed_piece` and `returned_piece`, each after the prefix of the configuration.

Moments are microseconds since the Unix epoch, the span of a rental is in seconds, and amounts are in minor units of the
currency beside them. Identifiers compare byte by byte. There is no foreign key.

## The lock

Every change of a rental runs in one transaction that locks its equipment, then their items, then the same items in the
stockroom, each in the order of the identifiers. Two people who ask for the last piece at the same moment get one rental
and one refusal.

- A transaction already open is refused on a server unless its isolation level is "read committed": under "repeatable
  read", the default of MySQL and MariaDB, it could still see the piece that has left. Call the services outside any
  transaction.
- Nothing is tried again after a deadlock. Doctrine's `RetryableException` goes up to the caller; the pages ask the
  person to try again. On MySQL and MariaDB, two equipments added at the same moment may end so; on MariaDB from 11.6.2
  on, so may a gesture on a rental whose erasure is asked for at that moment.
- `RentalDeposits::release()` calls the payment provider under the lock: a slow provider makes the others wait.

## Limits

- The stock counted is that of today, even for a rental in three months.
- A movement of the stockroom made outside `StockroomTransactions::run()` does not wait for the lock.
- SQLite locks the whole file: it suits tests and one counter, not several at once.
