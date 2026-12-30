# Upgrade

[Français](UPGRADE.fr.md)

What changes from one minor version of `phil/convention-bundle` to the next, and what an application does about it. The
[changelog](CHANGELOG.md) lists every change.

## From 0.2 to 0.3

### A table for the refunds handled

The programme keeps the identifier of each refund it handled, so that a refund received again withdraws no other seat.
With the ORM, write and run the migration as you deploy:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

It creates `phil_convention_refunds` and changes no other table. Without the ORM, add the table from
`ProgrammeTables::configure()`. Until it exists, the refund of an order that holds seats fails in `SessionRefunds`.

Refunds handled by 0.2 are not in the table: one of them announced again after the upgrade is handled as new. Finish the
interrupted refunds of phil/commerce-bundle before upgrading, and check the seats of the orders refunded in part.

### A store of your own

`ProgrammeStore` gains `recordRefund(string $id, string $order): bool`: it keeps the identifier and returns true, or
returns false when it was kept already. What it writes is undone with the rest when the work of `transactional()` fails.
