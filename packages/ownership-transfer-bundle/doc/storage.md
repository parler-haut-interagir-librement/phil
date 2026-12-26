# Storage

## The table

`phil_ownership_transfers` holds every transfer, pending and ended, one row each:

| Column | Type | What it holds |
|---|---|---|
| `id` | string, 26 | The ULID of the transfer, its primary key |
| `resource_type`, `resource_id` | string, 32 and 191 | The resource |
| `pending_resource` | string, 224, null | The key of the resource while the transfer is pending, null once it ended |
| `from_member`, `to_member` | string, 191, null | The former owner and the recipient; null when the resource had no owner, or once forgotten |
| `kept_role` | string, 32, null | The role the former owner keeps |
| `status` | string, 16 | `pending`, `accepted`, `declined`, `cancelled`, `expired` or `forced` |
| `offered_at`, `expires_at`, `settled_at` | `datetime_utc_immutable` | When it was offered, until when, when it ended |
| `settled_by` | string, 191, null | The member who ended it, null when the library did |
| `reason` | text, null | Why an administrator forced it |

Its indexes: `pending_resource`, unique; the resource and its offers in order; the recipient and the status; the author
and the status; the status and the expiry; the member who settled it. On MySQL and MariaDB the identifiers take the
`utf8mb4_bin` collation, so that they compare byte by byte, as PostgreSQL and SQLite compare them.

## One pending offer per resource

Every platform lets a unique index hold many nulls: `pending_resource`, filled only while the offer waits, keeps one
pending offer per resource. Of two requests that offer the same resource at once, the second meets the index and gets
`TransferPending`, as if it had read the first. The `INSERT` runs in a transaction of its own — a savepoint when the
application's is open —, so that the refusal does not abort the application's transaction on PostgreSQL.

A save reads whether the row exists, then updates or inserts it: MySQL counts the rows an `UPDATE` changes, not those
it matches. The transfers are read in the order they were offered, by instant then by identifier, a ULID that grows
with time. A row the bundle never writes — an unknown status, a malformed identifier or instant — is refused with
`StoredTransferUnreadable` rather than guessed at.

The role of the application needs `SELECT`, `INSERT`, `UPDATE` and `DELETE` on the table.

## The expiry

An offer is never answered once its time ran out, whether or not anything ran: the library compares the expiry on each
read. The expiry only ends those offers in the table, earliest first, a thousand at a time, so that each sends
`TransferExpired` and the application tells the owner. It runs on the message `ExpireOffers`, which the schedule
`phil_ownership_transfer` sends every period, and on the command `phil:ownership-transfer:expire`.

## Privacy

With phil/privacy-bundle installed, the module `ownership_transfer` answers a member's requests:

- the export gives every transfer the member gave, received or settled, as `Transfer::toArray()` writes it;
- the erasure cancels the offers the member made or received, then takes their name off every transfer. The transfers
  stay, so the history of each resource keeps its dates and statuses for its other owners; the report says
  `anonymised`. Running it again finds nothing more and reports the same.

The reason of a forced transfer is shown to the new owner and given in their export, and the erasure keeps it: a name
written in it stays. The form tells the administrator so.

When a resource is deleted, the application calls `OwnershipTransfers::forgetResource()`, which removes its transfers.
