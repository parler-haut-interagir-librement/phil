# Installation

```sh
composer require phil/library-bundle
```

The bundle needs PHP 8.5 or later, Symfony 8.2.2 or later, Doctrine ORM 3.7 and DBAL 4.5 or later, Twig and Symfony UX
Twig Components. With Symfony Flex, the recipe registers the bundle and writes its configuration and routes; otherwise:

```php
// config/bundles.php
Phil\LibraryBundle\PhilLibraryBundle::class => ['all' => true],
```

## The schema

With DoctrineBundle, the bundle maps its entities itself; the application's migrations create three tables,
`phil_library_title`, `phil_library_copy` and `phil_library_loan`:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Moments are kept in `datetime_utc_immutable` columns. A copy's barcode is unique; removing a title removes its copies
and their loans.

### Collation of the keys

**Keys compare byte by byte**, as PHP compares them: the loans of `Ann` are never those of `ann`, and
`g-1` and `G-1` are two barcodes. `BinaryKeysListener`
gives these fields the binary collation when the ORM loads their metadata on MySQL or MariaDB; the mapping itself stays
the same on every platform.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_library_copy` | `barcode`, `stockroom_item` |
| `phil_library_loan` | `member` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: their
columns keep the default.

### Upgrading from 0.2

Until 0.3, these columns kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings them to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. The server rewrites
the tables and holds the writes meanwhile: choose a quiet moment for large ones. Every row is kept. On PostgreSQL and
SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** Each loan kept its own row, under the member it was
made for: from the migration on, each member sees theirs only, and the limits count theirs only. Forgetting `Ann` before
the migration also took the name of `ann` off their loans: the desk finds them by the copy.

The identifier of a member never holds a space: the final spaces that `utf8mb4_bin` ignores cannot confuse two of them.

## The routes

```yaml
# config/routes/phil_library.yaml
phil_library:
    resource: '@PhilLibraryBundle/config/routes.php'
    prefix: /library
```

The staff pages ask for the roles of `roles` — `ROLE_LIBRARIAN` by default —, so the application's security gives
that role to its librarians. Without security, those pages are refused to everyone. See [Pages](pages.md).

## The recipes of the kit

The templates draw their parts with recipes of the PHIL UX kit, installed in the application by the Symfony UX
Toolkit:

```sh
php bin/console ux:install alert --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install badge --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install button --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install card --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install table --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
```

## Optional packages

| Package | What it adds |
|---|---|
| `symfony/messenger` | The reminders sent as messages the application handles |
| `symfony/console` | `phil:library:send-reminders` and `phil:library:forget-history` |
| `phil/privacy-bundle` | A member's loans in the export and the erasure of their data |
| `phil/stockroom` | The stock moves of the copies that are items of a stockroom |
| `phil/stockroom-bundle` | The stockroom in the database, each movement locked to its item and kept in the loan's transaction when both share the connection |
| `easycorp/easyadmin-bundle` | The links of the library in a back office |
| `phil/search-bundle` | The titles in the site's search, indexed by the application |
