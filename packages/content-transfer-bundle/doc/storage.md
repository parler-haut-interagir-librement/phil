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
On MySQL and MariaDB the columns take the `utf8mb4_bin` collation: two items that differ by case or accent stay two.
Two imports of the same item at once both write its row: the second insert, refused by the key, becomes an update, in
a nested transaction that keeps the application's transaction alive on PostgreSQL.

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
