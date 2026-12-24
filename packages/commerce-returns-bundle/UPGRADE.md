# Upgrade

[Français](UPGRADE.fr.md)

What changes from one version of `phil/commerce-returns-bundle` to the next, and what an application does about it. The
[changelog](CHANGELOG.md) lists every change.

## From 0.4.0 to 0.4.1

### Two columns for the taxes of the delivery

A return that gives the delivery back now gives its taxes back too, kept apart on the return and on its credit note.
Generate the migration with `doctrine:migrations:diff` and run it before the new code serves a request. It holds these
statements, the same on MySQL, MariaDB, PostgreSQL and SQLite:

```sql
ALTER TABLE phil_commerce_return ADD delivery_taxes BIGINT DEFAULT 0 NOT NULL;
ALTER TABLE phil_commerce_return_credit_note ADD delivery_taxes BIGINT DEFAULT 0 NOT NULL;
```

The returns and credit notes already stored read zero, and keep the value they had: the taxes an earlier return did not
give back are not made up for. To find them, list the returns whose `delivery_refund` is above zero, and compare each
with the taxes of the delivery on the order's receipt.

An application that taxes the delivery itself, without `phil/commerce-logistics-bundle`, gives its tax adjustments the
origin `shipping`, or they stay out of the return. See [The delivery](doc/returns.md#the-delivery).
