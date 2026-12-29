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

Run the migration that `doctrine:migrations:diff` writes **before** the new code answers: the ORM reads the new columns
on every page. Every row is kept.

**On every platform**, it adds the version of the claims and the count of the changes of their receipts:

```sql
ALTER TABLE phil_expense_claim ADD receipt_changes INT DEFAULT 0 NOT NULL;
ALTER TABLE phil_expense_claim ADD version INT DEFAULT 1 NOT NULL;
```

From then on, a flush may throw `OptimisticLockException`: see [Two requests at once](expenses.md#two-requests-at-once).
Before it, a line could join a claim while it was submitted. To find such claims, look among those `submitted` or
`approved` with `required_approvals` at 1 for a `total` above your `second_approval_above`, and return them to their
requester when they are not approved yet.

**On MySQL and MariaDB**, the columns of the table above kept the default collation of the connection until 0.2. The
migration brings them to `utf8mb4_bin`; it was tried on MySQL 8.4 and MariaDB 11.8. The server rewrites the tables and
holds the writes meanwhile: choose a quiet moment for large ones.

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
