# Installation

```sh
composer require phil/easy-read-bundle
```

With Symfony Flex, the recipe registers the bundle and copies `config/packages/phil_easy_read.yaml`: the French and
English locales in the draft form, and the approvals of readers an easy-read version needs, left at one. Without Flex,
register the bundle in `config/bundles.php`:

```php
Phil\EasyReadBundle\PhilEasyReadBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2.2 or later and Doctrine DBAL 4.6 or later. It installs
`phil/easy-read`, `doctrine/dbal`, `symfony/clock`, `symfony/config` and `symfony/dependency-injection`.

## The tables

The versions live in two tables of the DBAL connection `default`, under the prefix `phil_easy_read_`:

| Table | What it holds |
|---|---|
| `phil_easy_read_version` | One row per version: its content item, level, locale, audience, text, the fingerprint of its source, its author, reviser and disclosure, its status and instants, its justifications and its withdrawal. |
| `phil_easy_read_review` | The reviews of each version's current round, in the order they were given. |

The column `validated_slot` holds, for a validated version only, the SHA-256 of its content item, level and locale,
under a unique index: the database refuses a second validated version of the same slot, saved by a concurrent review,
and the store throws `ValidationConflict`. On MySQL and MariaDB, the identifiers take the `utf8mb4_bin` collation, so
that `Page-7` and `page-7` stay apart, and the text a MEDIUMTEXT.

With `doctrine/orm`, the bundle adds both tables to the schema the ORM generates, so that a migration creates them:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Without the ORM, create them from `EasyReadTables::configure()`, which adds them to a DBAL schema for the platform of
the connection. The role of the application needs `SELECT`, `INSERT`, `UPDATE` and `DELETE` on both.

## Optional packages

Each part is wired when its package is installed, and left out otherwise:

| Package | What it brings |
|---|---|
| `doctrine/orm` | The tables in the schema the ORM generates. |
| `symfony/form` | `DraftType`, `ReviseType`, `JustificationsType` and `ReviewType`. |
| `symfony/translation` | The labels and errors of the forms, and the heading of the version, in English and in French. |
| `twig/twig` | `phil_easy_read_current()`, `phil_easy_read_logo()` and `@PhilEasyRead/version.html.twig`. |
| `phil/privacy-bundle` | The versions a member wrote or reviewed in their export, and their name taken off by the erasure. |
