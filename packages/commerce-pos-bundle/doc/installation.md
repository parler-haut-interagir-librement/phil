# Installation

## Requirements

| Requirement | Version | Why |
|---|---|---|
| PHP | 8.5 or later | The floor the module declares and is tested on |
| `ext-filter` | any | Reads the options of `phil:commerce-pos:untaxed-sales` |
| `ext-mbstring` | any | Counts the characters of names, labels and notes |
| `phil/commerce-bundle` | ^0.2@dev or ^0.3@dev | The core: its orders, `OrderModifier`, payments and `PaymentGateway`, and the `Tip` adjustment |
| `phil/ddd-bundle` | ^0.1@dev | `InvalidValue` and `DomainError` |
| `phil/money` | ^0.1@dev | Cash, payments, reports |
| `doctrine/orm` | ^3.7 | The mapping attributes of the twelve entities, and the repository adapter |
| `psr/clock` | ^1.0 | The moment an offline sale is imported |
| `symfony/http-foundation` | ^8.2 | The controllers registers send offline sales to and processors send notifications to |
| `symfony/polyfill-php86` | ^1.37 | PHP's `SortDirection`, which the repository's queries pass to the ORM, on PHP 8.5 |
| `symfony/uid` | ^8.2 | Session and movement identifiers |
| `symfony/dependency-injection`, `symfony/config` | ^8.2 | The bundle class and its configuration tree |
| `@hotwired/stimulus` | ^3.0, the application's | The offline queue's controller |
| `symfony/password-hasher`, `symfony/rate-limiter` | ^8.1, ^8.2, suggested | The cashier switch by PIN, when enabled |
| `symfony/asset-mapper`, `symfony/stimulus-bundle` | ^8.2, ^3.7, suggested | Serving and registering the Stimulus controller |

## Installing

```sh
composer require phil/commerce-bundle phil/commerce-pos-bundle
```

## Registering

Register the core and the module; the order of the two lines does not matter.

```php
// config/bundles.php
return [
    // ...
    Phil\CommerceBundle\PhilCommerceBundle::class => ['all' => true],
    Phil\CommercePosBundle\PhilCommercePosBundle::class => ['all' => true],
];
```

Registered without the core, the module fails the container build:

```text
PhilCommercePosBundle is a module of the core of commerce: register PhilCommerceBundle, from phil/commerce-bundle, too.
```

Every service reads the module's storage and the core's orders and payments: with DoctrineBundle, the module
registers them with its Doctrine adapter — generate a migration for its thirteen tables —; without it, nothing is
registered, and the application declares the services with its own adapters.

## Configuring

Every key is optional.

```yaml
# config/packages/phil_commerce_pos.yaml
phil_commerce_pos:
    recorded_methods: [debit, credit]   # methods taken on a terminal that is not connected; never "cash"
    tip_label: 'Tip'                    # how a tip reads on the receipt
    layaway_deposit: 200000             # the deposit of a layaway, in parts per million of the order
    cash_difference_threshold: 500      # the cash over or short, in minor units, the report flags; none by default
    closing:
        blind: false                    # count the drawer without seeing what it should hold
        approval_threshold: 1000        # a difference beyond it, in minor units, waits for an approval; none by default
    terminals:
        method: card_present            # the core's payment method of the connected terminals
        fake: false                     # the fake adapter, for tests and development only
    cashier_pin:
        enabled: false                  # the cashier switch by PIN, off by default
        limiter: limiter.cashier_pin    # the rate limiter factory that bounds the attempts, required when enabled
    qr_payment_methods: [stripe_checkout] # the core's online methods shown as a QR code; none by default
    discount_labels:                    # the labels the scanner reads, by barcode; none by default
        DMG-20: { share: 2000, reason: 'Damaged box' }        # 20 %, in basis points
        LAST-5: { amount: 500, reason: 'Last copy' }          # 5.00, in minor units
    receipt:                            # the words of the thermal receipt
        order: 'Order'
        subtotal: 'Subtotal'
        total: 'Total'
        included: 'Incl.'               # before a tax the prices include
        rounding: 'Rounding'            # the cash rounded to the register's increment
        tendered: 'Tendered'
        change: 'Change'
        you_save: 'You save'
        decimal_separator: '.'          # "." or ","
        methods: { cash: 'Cash' }       # how each payment method reads; a method not named reads as is
```

The cashier switch needs a rate limiter the application declares, with `symfony/rate-limiter`:

```yaml
# config/packages/rate_limiter.yaml
framework:
    rate_limiter:
        cashier_pin:
            policy: fixed_window
            limit: 5
            interval: '15 minutes'
```

## Routing

Registers send their offline sales to one URL. Route `POST` requests to the controller, behind the access control
of the staff:

```yaml
# config/routes/pos.yaml
pos_offline_sales:
    path: /register/offline-sales
    methods: [POST]
    controller: Phil\CommercePosBundle\Infrastructure\Http\OfflineSaleController
```

The processors of the connected terminals send their notifications to another, outside any login, since each
adapter verifies the signature:

```yaml
pos_terminal_notifications:
    path: /register/terminal-notifications
    methods: [POST]
    controller: Phil\CommercePosBundle\Infrastructure\Http\TerminalNotificationController
```

## The Stimulus controller

The controller ships in `assets/src/`, declared in `assets/package.json` as `offline-queue`, fetched lazily. With
AssetMapper and StimulusBundle, the module adds `assets/src/` to AssetMapper's paths under
`@phil/commerce-pos-bundle`; enable the package in `assets/controllers.json`, as Symfony Flex writes it:

```json
{
    "controllers": {
        "@phil/commerce-pos-bundle": {
            "offline-queue": {"enabled": true, "fetch": "lazy"}
        }
    }
}
```

It is then named `phil--commerce-pos-bundle--offline-queue`. See [offline.md](offline.md).

## Upgrading to 0.6

On MySQL and MariaDB, these columns take the `utf8mb4_bin` collation, as the order numbers and the customers of
`phil/commerce-bundle` 0.8 do:

| Table | Columns |
|---|---|
| `phil_commerce_pos_cash_movement` | `by_whom` |
| `phil_commerce_pos_cashier_pin` | `user_identifier` |
| `phil_commerce_pos_held_sale` | `held_by`, `order_number` |
| `phil_commerce_pos_layaway` | `customer`, `order_number` |
| `phil_commerce_pos_line_note` | `line`, `order_number` |
| `phil_commerce_pos_payment` | `order_number` |
| `phil_commerce_pos_sale` | `by_whom`, `order_number` |
| `phil_commerce_pos_session` | `approved_by`, `closed_by`, `opened_by` |

`doctrine:migrations:diff` writes one migration for this module and `phil/commerce-bundle`; run it with
`doctrine:migrations:migrate`. Every row is kept. The server rewrites the tables and holds the writes meanwhile:
choose a quiet moment for large ones. On PostgreSQL and SQLite the collation changes nothing: the diff holds only the
[three new columns](../UPGRADE.md#three-columns), which it adds on MySQL and MariaDB as well.

The old collation took `a-1` for `A-1`: a row written under another case than its order's was found with it, and no
longer is after the migration. List those rows **before** the migration, and write the order's exact number in them.
Nothing listed, nothing to do:

```sql
SELECT 'phil_commerce_pos_held_sale.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_pos_held_sale x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_pos_layaway.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_pos_layaway x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_pos_line_note.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_pos_line_note x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_pos_payment.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_pos_payment x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_pos_sale.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_pos_sale x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY);
```

It also took `ann` for `Ann`. When the application wrote one person in two ways, what belongs to them is split after
the migration: list these people **before** it, and write the identifier the application uses today. Nothing to do for
two different people:

```sql
SELECT p.person, GROUP_CONCAT(DISTINCT CONVERT(p.person USING utf8mb4) COLLATE utf8mb4_bin) AS spellings FROM (
    SELECT by_whom AS person FROM phil_commerce_pos_cash_movement WHERE by_whom IS NOT NULL
    UNION ALL SELECT user_identifier AS person FROM phil_commerce_pos_cashier_pin WHERE user_identifier IS NOT NULL
    UNION ALL SELECT held_by AS person FROM phil_commerce_pos_held_sale WHERE held_by IS NOT NULL
    UNION ALL SELECT customer AS person FROM phil_commerce_pos_layaway WHERE customer IS NOT NULL
    UNION ALL SELECT by_whom AS person FROM phil_commerce_pos_sale WHERE by_whom IS NOT NULL
    UNION ALL SELECT approved_by AS person FROM phil_commerce_pos_session WHERE approved_by IS NOT NULL
    UNION ALL SELECT closed_by AS person FROM phil_commerce_pos_session WHERE closed_by IS NOT NULL
    UNION ALL SELECT opened_by AS person FROM phil_commerce_pos_session WHERE opened_by IS NOT NULL
) p GROUP BY p.person HAVING COUNT(DISTINCT CONVERT(p.person USING utf8mb4) COLLATE utf8mb4_bin) > 1;
```

A cashier whose PIN was refused because another's identifier differs by case only has none: they choose one after the
migration.
