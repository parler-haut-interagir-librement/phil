# Upgrade

[Français](UPGRADE.fr.md)

What changes from one version of `phil/commerce-returns-bundle` to the next, and what an application does about it. The
[changelog](CHANGELOG.md) lists every change.

## From 0.5.0 to 0.6.0

On MySQL and MariaDB, these columns take the `utf8mb4_bin` collation, as the order numbers and the customers of
`phil/commerce-bundle` 0.8 do:

| Table | Columns |
|---|---|
| `phil_commerce_return` | `order_number` |
| `phil_commerce_return_credit_note` | `order_number` |
| `phil_commerce_return_order_lock` | `order_number` |

`doctrine:migrations:diff` writes one migration for this module and `phil/commerce-bundle`; run it with
`doctrine:migrations:migrate`. Every row is kept. The server rewrites the tables and holds the writes meanwhile:
choose a quiet moment for large ones. On PostgreSQL and SQLite the diff is empty.

The old collation took `a-1` for `A-1`: a row written under another case than its order's was found with it, and no
longer is after the migration. List those rows **before** the migration, and write the order's exact number in them.
Nothing listed, nothing to do:

```sql
SELECT 'phil_commerce_return.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_return x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_return_credit_note.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_return_credit_note x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_return_order_lock.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_return_order_lock x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY);
```

Until 0.5, a return could not be written on MySQL and MariaDB at all: the column `lines`, a reserved word there, was
not quoted. The tables are the same, and that fix asks for no migration.

### A slip without an order

`ReturnSlip::$orderNumber` is `null` for a return without a receipt, instead of `no-receipt:` and the customer's
identifier. A `ReturnSlipRenderer` of your own leaves the order out then; `PagedMediaReturnSlips` does.

### Orders an exchange paid in full

Until 0.5, an order paid in full by an exchange was not announced by `OrderPurchased`. It is from now on; the orders
already paid that way are not announced afterwards. This query lists the orders an exchange paid, in part or in full:

```sql
SELECT DISTINCT order_number FROM phil_commerce_payment WHERE method = 'exchange';
```

Of those paid in full whose last payment was the exchange, grant by hand the courses, downloads and seats they bought.

## From 0.4.0 to 0.5.0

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
