# Moving a tenant

```sh
bin/console phil:tenancy:database:move retail tenant_retail      # to a database of its own
bin/console phil:tenancy:database:move retail shared             # back to the shared database
bin/console phil:tenancy:database:move retail tenant_retail --keep-source
bin/console phil:tenancy:database:move retail tenant_retail --purge=shared   # the rows left in the database before
```

A tenant moves from the shared database to one of its own, back, or between two dedicated databases. The target must
exist and be migrated beforehand: `phil:tenancy:database:create` creates and migrates the database of a tenant already
placed there, so a database that no tenant uses yet is prepared with the server's own tools and the application's
migrations. The placement service must implement `PlacementStore`, through which the move records the new placement:
`placement: dbal` gives one, on a table of the shared database ([Placements and suspensions in the
database](stores.md)). With the placements of `dedicated`, which the configuration fixes, the move is refused before
anything is copied.

## The steps

1. **The move takes the lock of the tenant**, then reads its placement. A second move of the same tenant is refused
   while the first one runs. The lock is held by the server of the shared database, `GET_LOCK()` on MySQL and MariaDB, an
   advisory lock on PostgreSQL, on a connection of its own: a process that dies releases it.
2. **The tables around the tenant are checked.** A table that is not tenant-scoped, but whose rows reference the
   tenant's, stops the move ([Limits](#limits)).
3. **The tenant is suspended.** Its requests are answered with a `503`, and its messages wait for the retry. The move
   then waits `move.drain` seconds, 30 by default, for the requests and the messages already started to finish.
4. **Its rows are copied.** In one transaction on the target, any rows of the tenant left there by an earlier move are
   deleted, then every table of the tenant is copied, in the order of the copy plan. On PostgreSQL, the sequence of
   each generated key is moved up to the largest key, never back.
5. **The copy is verified.** In a transaction on the source that locks each row it reads, each table is read again, in
   the source and in the target, row by row in the order of its key, and the two are compared by a SHA-256 of every
   column of every row.
6. **The placement is recorded** in the `PlacementStore`, once the lock of the move and the placement read at the start
   are found unchanged.
7. **The source is emptied** of the tenant's rows, unless `--keep-source`, and its transaction ends: a write to a copied
   row since the comparison has waited, instead of being lost. If that fails, the tenant is served from its target
   already: the rows left in the source are only unused, and a warning is logged.
8. **The source is read once more.** Rows of the tenant found there come from a write that was waiting: the command lists
   them, and leaves them there.
9. **The tenant is resumed.**

Until the placement is recorded, any failure rolls the move back: the old placement is recorded again, the rows copied
to the target are deleted, and the tenant is resumed in its source, unchanged. The command prints why and ends with `1`.
When the lock was lost, or the placement was changed by something else, the copied rows are left in the target, where
they may be those of another move, and an error is logged: the next move to that database replaces them.

## Before a move

The suspension stops the requests and the messages that come in; `move.drain` gives time to those already started. Set it
to the longest one that writes, and stop what does not go through either: scheduled tasks, workers of other
applications, commands running in the tenant. Nothing else prevents one of them, already in the database of the tenant,
from writing there after the move.

## Stopping and resuming

SIGINT and SIGTERM stop the move when the `pcntl` extension is installed. Until the placement is recorded, the move is
rolled back; from then on, it is finished. Either way the command ends with 128 plus the signal, `143` for SIGTERM.

A process killed during a move leaves the tenant suspended. Run the same command again:

- when the placement was not recorded, the move starts over;
- when it was, the command resumes the tenant and says so. The source may still hold its rows: delete them with
  `--purge`.

## Purging a former database

`--purge=<database>` moves nothing. It deletes the rows the tenant left in that database, kept by `--keep-source` or by
a move that was interrupted; the target is the database the tenant lives in now, named to confirm it. The tenant has
lived there since, so the two are not compared: the rows of the former database whose key the current one does not have
are counted. When there are some, deleted since or never copied, the command lists them and asks; without interaction,
nothing is deleted.

The source and the target are read and written through two connections of their own, opened with the parameters of the
managed connection pinned to each database, in the tenant, and closed at the end.

## The copy plan

`CopyPlan` reads the tables of a tenant from the mapping of `entity_manager`:

1. the table of each root entity marked `#[TenantScoped]`, after the tenant-scoped tables its own table references,
   ties in the order of their names;
2. the table of each subclass of a joined hierarchy, after its parent's, reached through the root's key;
3. the join table of each many-to-many association that a tenant-scoped entity owns, reached through the owner's key.

Deleting goes the other way.

## Limits

- **Keys unique across databases.** A row keeps its key. A tenant moved into a database where another tenant already
  holds the same key — integer keys generated by each database — fails on the unique constraint, and the move is
  rolled back. Keys that are unique everywhere, such as UUIDs or ULIDs, move freely.
- **References between tenant-scoped tables must be acyclic.** Tables that reference each other cannot be ordered:
  the plan refuses them with `TenantNotCopyable`. A table that references itself is ordered by its key, which usually
  puts a parent first.
- **One column to reach a tenant.** A joined subclass or a join table is reached through a key of one column; a key of
  several columns is refused.
- **Only what the mapping knows.** Tables that are not tenant-scoped are not copied: each database holds its own
  reference data.
- **No row outside the tenant that references its own.** An entity without `#[TenantScoped]` associated to a tenant-scoped
  one, a many-to-many association it owns, or a table with a foreign key to the tenant's, mapped or not, is not copied,
  and emptying the source would delete its rows in cascade, change them, or fail. The move is refused with
  `TenantNotCopyable`, which names the tables, before the tenant is suspended. Scope them to the tenant, or move with
  `--keep-source`. A target that already holds rows of the tenant is refused too, with `--keep-source` as well, since
  those rows are replaced; so is `--purge`.
- **Index the tenant column.** On MySQL and MariaDB, a table without an index on it is locked whole while it is compared
  and emptied, for every tenant.
- **MySQL, MariaDB and PostgreSQL.** Another server has none of these locks, and the move is refused. On PostgreSQL, the
  lock needs a direct connection, or a pooler in session mode. `GET_LOCK()` is local to a node: on a Galera cluster, run
  the moves of a tenant through one node.
- **One server per move.** The source and the target are read with the platform of the shared connection.

## The cache, Messenger and the migrations

The cache of the tenant stays valid: it is scoped by the tenant's reference, and the data did not change. Messages that
waited during the move are handled, once the tenant is resumed, in its new database. The next run of
`phil:tenancy:database:migrate` migrates the database the tenant is in now.
