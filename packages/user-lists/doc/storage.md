# Storage

## The port

`Contract\UserListsStoreInterface` keeps the lists and their members. It holds the bounds itself: it counts and writes
as one step, so that two requests at once never take an owner past `MAX_LISTS` or a list past `MAX_MEMBERS`.
`add()` refuses a new list past the owner's bound, and `addMembers()` a batch that would take the list past its bound,
both with `Exception\ListLimitReached`; `addMembers()` puts on only the members not on the list yet, and gives them back,
so that the service announces only those.

A store keeps no state between requests other than what it stores, so that `UserLists` stays safe in a worker.

## In memory

`InMemoryUserListsStore` keeps everything in arrays, lost with the object: for tests, scripts and a single process.

## On Doctrine DBAL

`Dbal\DbalUserListsStore` keeps the lists in three tables of a Doctrine DBAL connection. It runs on SQLite, MySQL and
PostgreSQL, and is tested on SQLite, MySQL 8.4 and PostgreSQL 17. `doctrine/dbal` is suggested, not required: an
application that keeps its lists in a database installs it.

| Table | Columns | Key and indexes |
|---|---|---|
| `phil_user_list` | `id`, `owner_id`, `title`, `description`, `visibility`, `is_exclusive`, `replies_policy`, `created_at`, `updated_at` (in UTC) | Primary key on `id`; index on `owner_id` and `created_at` |
| `phil_user_list_member` | `list_id`, `member_id`, `position` | Primary key on `list_id` and `member_id`; indexes on `member_id`, and on `list_id` and `position` |
| `phil_user_list_owner` | `owner_id` | Primary key on `owner_id` |

Identifiers are compared byte for byte: on MySQL, whose default collation is blind to case, list identifiers take the
`ascii_bin` collation and members `utf8mb4_bin`, so that `bob` and `Bob` stay two members.

The store adds its tables to a schema that lacks them, under the name it was given — `phil_user_list` by default, the
others taking its name followed by `_member` and `_owner`:

```php
use Doctrine\DBAL\Schema\Schema;
use Phil\UserLists\Dbal\DbalUserListsStore;

$store = new DbalUserListsStore($connection);
$schema = $store->configureSchema(Schema::editor()->create());
```

A Doctrine Migrations migration calls it on the schema it is given; an application on the ORM calls it from a
`postGenerateSchema` listener, so that `doctrine:schema:update` and `make:migration` see the tables. A table name is
checked before it reaches SQL: up to 40 lowercase letters, digits or `_`, not starting with a digit, which leaves room
for the suffixes within PostgreSQL's 63 bytes.

### The bounds under concurrent requests

The members of a list are put on it under a lock of the list's row (`SELECT … FOR UPDATE`), then counted by a
statement of their own: a second request adding to the same list waits for the first to end, and counts what it wrote.
The lists of an owner are made under a lock of the owner's row in `phil_user_list_owner`, written the first time they
make a list, so that their first lists wait for one another too; locking the owner's lists would leave those free on
PostgreSQL, which has no row to lock yet. Deleting a list takes the same lock first, so that both wait in the same
order. SQLite has no row lock: the first write of a transaction locks the whole database, and a second writer waits or
fails with a busy error.

The count is read by a statement of its own because PostgreSQL's statement that waits for a lock reads the rows of when
it started, and MySQL reads a transaction's snapshot from its first plain read on. Called inside a transaction that has
read already, under MySQL's REPEATABLE READ, the count may miss what another request wrote meanwhile: call the store
outside such a transaction, or under READ COMMITTED.

A row the store did not write — a column of the wrong type, an unknown visibility — is refused with
`UnexpectedValueException` rather than read as something else.
