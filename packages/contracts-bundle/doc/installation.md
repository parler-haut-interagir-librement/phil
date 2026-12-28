# Installation

```sh
composer require phil/contracts-bundle
```

Then register the bundle in `config/bundles.php`, after DoctrineBundle:

```php
Phil\ContractsBundle\PhilContractsBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2 or later and the Doctrine ORM 3.8 or later. Without DoctrineBundle the
bundle registers no service: an application storing contracts otherwise declares them itself, with its own
`ContractRepository`.

## The tables

With DoctrineBundle, the bundle maps its domain models — `phil_contract`, `phil_contract_signer` and
`phil_contract_journal` — and Doctrine Migrations generates them with the application's own:

```sh
bin/console doctrine:migrations:diff
```

### Collation of the keys

**Keys compare byte by byte**, as PHP compares them: the contracts and the signatures of `Ann` are never those of `ann`.
`BinaryKeysListener` gives these fields the binary collation when the ORM loads their metadata on MySQL or MariaDB; the
mapping itself stays the same on every platform.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_contract` | `party` |
| `phil_contract_signer` | `reference` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: their
columns keep the default.

### Upgrading from 0.1

Until 0.2, these columns kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings them to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. It was tried on MySQL
8.4 and MariaDB 11.8. The server rewrites the tables and holds the writes meanwhile: choose a quiet moment for large
ones. Every row is kept. On PostgreSQL and SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** An export of the data of `ann` made before the
migration also held the contracts and the signatures of `Ann`: if it was handed over, treat it as a disclosure. The
tables themselves mixed nothing: each contract kept its own party. An application that wrote one person in two ways,
such as `Ann` and `ann`, now has two: bring the rows to one spelling before the migration.

`utf8mb4_bin` ignores the spaces that end a text. The bundle compares the parties and the references of the signers with
their length, so that `ann` followed by a space never exports what is of `ann`.

## The daily command

Reminders, expiries and endings are run once a day, by cron or Symfony Scheduler:

```sh
bin/console phil:contracts:follow-up
```

## Sending the links

The bundle sends no mail: the application listens to `SignatureRequested` and mails the signer a link to its own
signing page, built from the event's token. The page calls `Contracts::open()`, shows the document, then calls
`Contracts::sign()` or `Contracts::decline()`; see [Contracts](contracts.md).

## Optional packages

| Package | What it adds |
|---|---|
| symfony/console | The command `phil:contracts:follow-up`. |
| phil/privacy-bundle | The contracts and signatures in a person's access request. |
