# Storage

## The identity map

`phil_content_transfer_identities` keeps, for each source site, the record of the target site each item became:

| Column | Type | What it keeps |
|---|---|---|
| `origin` | string(100) | The identifier of the source site. |
| `kind` | string(32) | The item's kind. |
| `source_id` | string(191) | The item's identifier on the source site. |
| `target_id` | string(191) | The record's identifier on the target site. |

The primary key is `origin`, `kind`, `source_id`; an index on `kind`, `target_id` finds the item a record came from.
On MySQL and MariaDB the columns take a binary collation that does not pad, `utf8mb4_0900_bin` (MySQL 8.0.17 or later)
or `utf8mb4_nopad_bin` (MariaDB): two items that differ by case, accent or trailing spaces stay two. Each identifier is
matched byte for byte whatever the collation of the table; an item a table under another collation cannot hold beside
another is refused with `IdentityCollision`, never written over it.
Two imports of the same item at once both write its row: the second insert, refused by the key, becomes an update, in
a nested transaction that keeps the application's transaction alive on PostgreSQL.

### Upgrading from 0.1

On MySQL and MariaDB, the migration changes the collation of every text column from `utf8mb4_bin` to the one above.
Under `utf8mb4_bin` no two keys could differ by trailing spaces alone, so the change cannot fail on duplicates. An item
imported as `42 ` while `42` was there updated, or linked to, the record of `42`, and the other way round: list the
rows whose `source_id` ends with a space, check the records they point to, and import those items again.

```sql
SELECT origin, kind, source_id, target_id FROM phil_content_transfer_identities WHERE source_id LIKE '% ';
```

## The receipts

`phil_content_transfer_receipts` keeps one row per package received:

| Column | Type | What it keeps |
|---|---|---|
| `id` | string(26) | A ULID, in the order of reception. |
| `origin` | string(100) | The site the package comes from. |
| `source` | string(100), null | The configured source it was pulled from; null for a file. |
| `sha256` | string(64) | The digest of the document as received. |
| `exported_at`, `received_at` | datetime, UTC | When it was exported, and received. |
| `items` | integer | How many items it holds. |
| `allow_localhost` | boolean | Whether it was read with base addresses on localhost. |
| `imported_at` | datetime, UTC, null | When it was imported last. |
| `report` | text, null | The counts of each action and of the links left, in JSON. |
| `package` | text (`LONGTEXT` on MySQL), null | The document, until it is let go after its import. |

A row the bundle never writes — an unknown action, a count that is not a number, an instant that is not one — is
refused with `StoredReceiptUnreadable`.

## What is kept

A package holds what the source site chose to give: titles, bodies, the bytes of media files. It stays in its table
from its reception to its import, then is let go; its receipt keeps only its origin, its digest, its instants and its
counts. `keep_packages: true` keeps it, to be imported again without a new pull.

Nothing is deleted on its own: run `phil:content-transfer:purge` every day. It drops the packages older than
`import.retention_days`, those `keep_packages` keeps included, and their receipts, except the last one imported from
each site, kept without its package. The identity map stays: without it, the next import would copy everything again.

## Backups

Back up and restore the bundle's tables together with the records they name. If only the tables go back in time, the
pages imported since are unknown, and importing their package again creates them twice. If only the records go back, an
identity whose record is gone is created again, which is what you want. After a partial restore, run the import with
`--dry-run` and check the items to create.
