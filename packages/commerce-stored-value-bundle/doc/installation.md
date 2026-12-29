# Installation

## Requirements

| Requirement | Version | Why |
|---|---|---|
| PHP | 8.5 or later | The floor the module declares and is tested on |
| `ext-mbstring` | any | Counts the characters of holders and notes |
| `phil/commerce-bundle` | ^0.2@dev or ^0.3@dev | The core the module plugs into: its orders, payments, `SellableResolver` and `PaymentGateway` |
| `phil/ddd-bundle` | ^0.1@dev | `InvalidValue` and `DomainError` |
| `phil/money` | ^0.1@dev | Balances and movements |
| `phil/paged-media` | ^0.1@dev | The printed gift card |
| `doctrine/orm` | ^3.7 | The mapping attributes of instruments and movements, and the repository adapter |
| `doctrine/dbal` | ^4.5 | The unique constraint violation the adapter catches when another request issued an order's cards first |
| `doctrine/event-manager` | ^2.1 | The application's Doctrine listeners, given to the entity manager that stores an order's cards |
| `psr/clock` | ^1.0 | The moment a refund gives value back |
| `symfony/uid` | ^8.2 | Instrument and movement identifiers |
| `symfony/dependency-injection`, `symfony/config` | ^8.2 | The bundle class and its configuration tree |

## Installing

```sh
composer require phil/commerce-bundle phil/commerce-stored-value-bundle
```

## Registering

With Symfony Flex, the recipe of each package registers its bundle; the module's defaults need no configuration file.
Without Flex:

Register the core and the module; the order of the two lines does not matter.

```php
// config/bundles.php
return [
    // ...
    Phil\CommerceBundle\PhilCommerceBundle::class => ['all' => true],
    Phil\CommerceStoredValueBundle\PhilCommerceStoredValueBundle::class => ['all' => true],
];
```

Registered without the core, the module fails the container build:

```text
PhilCommerceStoredValueBundle is a module of the core of commerce: register PhilCommerceBundle, from phil/commerce-bundle, too.
```

## Configuring

Every key is optional.

```yaml
# config/packages/phil_commerce_stored_value.yaml
phil_commerce_stored_value:
    gift_card:
        label: 'Gift card'        # how a gift card line reads, before its value
        tax_category: exempt      # selling a gift card is, in most places, not taxed
        max_value: 100000         # the highest value sold, in minor units
    code_mail:
        enabled: false            # true to send the codes by email, with symfony/mailer
        from: ~                   # the address they are sent from, required when enabled
        from_name: ~              # the name beside it
        shop: ~                   # the name of the shop, required when enabled
        secret: '%kernel.secret%' # what the codes are sealed with until the transport sends them
```

Sending the codes by email needs `symfony/mailer`: see [Sending the code by
email](stored-value.md#sending-the-code-by-email).

Give the core a tax rate for the category, at zero where the sale of a gift card is not taxed.

## Storage

The services read a repository: with DoctrineBundle, the module registers them with its Doctrine adapter — generate a
migration for its two tables —; without it, only the gift card sellable is registered, and the application declares
the rest with its own adapter.

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

The module ships no migration: the application generates it from the mapping, as for its own entities.

### Upgrading from 0.2.4 or earlier

A table of batches, `phil_commerce_stored_value_batch`, keeps each batch's label, unique, its moment and its number of
cards ([Batches](stored-value.md#batches)); the instruments table gains a nullable column, `batch`, the identifier of
the batch a gift card was issued in, and its index. `doctrine:migrations:diff` writes the migration; it amounts to the
following.

MySQL and MariaDB:

```sql
CREATE TABLE phil_commerce_stored_value_batch (
    id CHAR(36) NOT NULL,
    label VARCHAR(64) NOT NULL,
    issued_at DATETIME NOT NULL,
    card_count INT NOT NULL,
    UNIQUE INDEX phil_commerce_stored_value_batch_label (label),
    PRIMARY KEY (id)
);
ALTER TABLE phil_commerce_stored_value_instrument ADD batch CHAR(36) DEFAULT NULL;
CREATE INDEX phil_commerce_stored_value_instrument_batch ON phil_commerce_stored_value_instrument (batch);
```

PostgreSQL (SQLite: `DATETIME` for `TIMESTAMP(0) WITHOUT TIME ZONE`):

```sql
CREATE TABLE phil_commerce_stored_value_batch (
    id CHAR(36) NOT NULL,
    label VARCHAR(64) NOT NULL,
    issued_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
    card_count INT NOT NULL,
    PRIMARY KEY (id)
);
CREATE UNIQUE INDEX phil_commerce_stored_value_batch_label ON phil_commerce_stored_value_batch (label);
ALTER TABLE phil_commerce_stored_value_instrument ADD batch CHAR(36) DEFAULT NULL;
CREATE INDEX phil_commerce_stored_value_instrument_batch ON phil_commerce_stored_value_instrument (batch);
```

The table starts empty, and the existing cards keep the column empty: they belong to no batch.

### Upgrading from 0.1

The movements table gains two nullable columns and two unique constraints, which keep value from being created twice
([Value created once](stored-value.md#value-created-once)): `issued_unit`, the rank of a card among the cards its order
issued, and `idempotency_key`. `doctrine:migrations:diff` writes the migration; it amounts to the following.

MySQL and MariaDB:

```sql
ALTER TABLE phil_commerce_stored_value_movement
    ADD issued_unit INT DEFAULT NULL,
    ADD idempotency_key VARCHAR(128) DEFAULT NULL;
CREATE UNIQUE INDEX phil_commerce_stored_value_movement_issued_unit
    ON phil_commerce_stored_value_movement (order_number, kind, issued_unit);
CREATE UNIQUE INDEX phil_commerce_stored_value_movement_idempotency_key
    ON phil_commerce_stored_value_movement (instrument, idempotency_key);
```

PostgreSQL:

```sql
ALTER TABLE phil_commerce_stored_value_movement ADD issued_unit INT DEFAULT NULL;
ALTER TABLE phil_commerce_stored_value_movement ADD idempotency_key VARCHAR(128) DEFAULT NULL;
CREATE UNIQUE INDEX phil_commerce_stored_value_movement_issued_unit
    ON phil_commerce_stored_value_movement (order_number, kind, issued_unit);
CREATE UNIQUE INDEX phil_commerce_stored_value_movement_idempotency_key
    ON phil_commerce_stored_value_movement (instrument, idempotency_key);
```

The existing rows keep both columns empty. A unique index lets any number of rows leave a column of it empty, on MySQL,
MariaDB, PostgreSQL and SQLite alike, so cards issued before the upgrade, and movements without a key, never collide;
the cards an order issues after it take the ranks that follow those it already had.

## Upgrading to 0.4

On MySQL and MariaDB, these columns take the `utf8mb4_bin` collation, as the order numbers and the customers of
`phil/commerce-bundle` 0.8 do:

| Table | Columns |
|---|---|
| `phil_commerce_stored_value_instrument` | `holder` |
| `phil_commerce_stored_value_movement` | `idempotency_key`, `order_number` |

`doctrine:migrations:diff` writes one migration for this module and `phil/commerce-bundle`; run it with
`doctrine:migrations:migrate`. Every row is kept. The server rewrites the tables and holds the writes meanwhile:
choose a quiet moment for large ones. On PostgreSQL and SQLite the diff is empty.

The old collation took `a-1` for `A-1`: a row written under another case than its order's was found with it, and no
longer is after the migration. List those rows **before** the migration, and write the order's exact number in them.
Nothing listed, nothing to do:

```sql
SELECT 'phil_commerce_stored_value_movement.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_stored_value_movement x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY);
```

It also took `ann` for `Ann`. When the application wrote one person in two ways, what belongs to them is split after
the migration: list these people **before** it, and write the identifier the application uses today. Nothing to do for
two different people:

```sql
SELECT p.person, GROUP_CONCAT(DISTINCT CONVERT(p.person USING utf8mb4) COLLATE utf8mb4_bin) AS spellings FROM (
    SELECT holder AS person FROM phil_commerce_stored_value_instrument WHERE holder IS NOT NULL
) p GROUP BY p.person HAVING COUNT(DISTINCT CONVERT(p.person USING utf8mb4) COLLATE utf8mb4_bin) > 1;
```

A grant made to one of two people while the other had a credit went to that credit, and stays there: the migration
cannot tell whose it is. The movements that name an order tell; list them **before** the migration too, then correct
what went to the wrong person:

```sql
SELECT i.id, i.holder, o.customer, m.id AS movement, m.order_number, m.amount
FROM phil_commerce_stored_value_movement m
    JOIN phil_commerce_stored_value_instrument i ON i.id = m.instrument
    JOIN phil_commerce_order o ON o.number = m.order_number
WHERE i.holder = o.customer AND CAST(i.holder AS BINARY) <> CAST(o.customer AS BINARY);
```

### Moments in UTC

Until 0.3, `occurred_at`, `opened_at` and `issued_at` held the local time of the moment given, without its zone. They
are written, compared and read in UTC from now on; the SQL type is the same, and the schema does not change. When PHP
and the application's clock were in UTC, there is nothing to do. Otherwise, convert the rows once, in a Doctrine
migration of the application, with the shop closed and before the new code writes anything, giving the zone the moments
were written in — `America/Toronto` here:

```sql
-- MySQL and MariaDB: named zones need the time zone tables (mysql_tzinfo_to_sql).
UPDATE phil_commerce_stored_value_movement SET occurred_at = CONVERT_TZ(occurred_at, 'America/Toronto', 'UTC');
UPDATE phil_commerce_stored_value_instrument SET opened_at = CONVERT_TZ(opened_at, 'America/Toronto', 'UTC');
UPDATE phil_commerce_stored_value_batch SET issued_at = CONVERT_TZ(issued_at, 'America/Toronto', 'UTC');

-- PostgreSQL
UPDATE phil_commerce_stored_value_movement SET occurred_at = (occurred_at AT TIME ZONE 'America/Toronto') AT TIME ZONE 'UTC';
UPDATE phil_commerce_stored_value_instrument SET opened_at = (opened_at AT TIME ZONE 'America/Toronto') AT TIME ZONE 'UTC';
UPDATE phil_commerce_stored_value_batch SET issued_at = (issued_at AT TIME ZONE 'America/Toronto') AT TIME ZONE 'UTC';
```

- **Without the time zone tables, `CONVERT_TZ` gives `NULL`**: `SELECT CONVERT_TZ('2026-01-01', 'America/Toronto',
  'UTC');` must answer a date first.
- **Never twice**: a second run moves every moment again.
- The night the clocks go back, an hour comes twice, and a stored local time does not say which one it was: a row of
  that hour may end an hour off.
- Rows written in two zones are told apart by a condition only the application knows.

`expires_at` is not converted: the day a card expires is the one it was given.
