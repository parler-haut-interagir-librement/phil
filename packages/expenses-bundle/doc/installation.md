# Installation

```sh
composer require phil/expenses-bundle
```

Then register the bundle in `config/bundles.php`, after DoctrineBundle:

```php
Phil\ExpensesBundle\PhilExpensesBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2 or later and the Doctrine ORM 3.8 or later. Without DoctrineBundle the
bundle registers the policy only: an application storing claims otherwise declares the other services itself, with its
own `ExpenseRepository`.

## The tables

With DoctrineBundle, the bundle maps its domain models — `phil_expense_claim`, `phil_expense_line`,
`phil_expense_receipt` and `phil_expense_journal` — and Doctrine Migrations generates them with the application's own:

```sh
bin/console doctrine:migrations:diff
```

### Collation of the keys

**Keys compare byte by byte**, as PHP compares them: the claims of `Ann` are never those of `ann`. `BinaryKeysListener`
gives these fields the binary collation when the ORM loads their metadata on MySQL or MariaDB; the mapping itself stays
the same on every platform.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_expense_claim` | `first_approver`, `paid_by`, `requester`, `second_approver` |
| `phil_expense_journal` | `actor` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: their
columns keep the default.

### Upgrading from 0.1

Until 0.2, these columns kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings them to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. It was tried on MySQL
8.4 and MariaDB 11.8. The server rewrites the tables and holds the writes meanwhile: choose a quiet moment for large
ones. Every row is kept. On PostgreSQL and SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** An export of the data of `ann` made before the
migration also held the claims of `Ann`, with their lines and receipts: if it was handed over, treat it as a disclosure.
The tables themselves mixed nothing: each claim kept its own requester. An application that wrote one person in two
ways, such as `Ann` and `ann`, now has two: bring the rows to one spelling before the migration.

`utf8mb4_bin` ignores the spaces that end a text. The bundle compares the requesters with their length, so that `ann`
followed by a space never exports what is of `ann`.

## The daily command

The repeating claims are drafted once a day, by cron or Symfony Scheduler:

```sh
bin/console phil:expenses:repeat
```

## Receipts

The bundle stores no file. The application keeps each receipt in its private storage, then attaches it to a claim by
its key, its name and its type; it serves the file only to the requester, the reviewers and the payer, as its roles
decide. See [Expenses](expenses.md).

## Optional packages

| Package | What it adds |
|---|---|
| symfony/console | The command `phil:expenses:repeat`. |
| phil/privacy-bundle | The claims of a person in their access request. |
