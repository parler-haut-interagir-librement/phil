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
