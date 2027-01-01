# Configuration

Every option has a default. This example sets them all:

```yaml
# config/packages/phil_equipment_rental.yaml
phil_equipment_rental:
    table_prefix: phil_equipment_rental_
    timezone: America/Toronto
    counter_hours: App\Rental\CounterHours
    hold_minutes: 30
    step: 60
    day_count: calendar
    deposit_holder: App\Rental\StripeDeposits
    renters: App\Rental\Renters
    keep_days: 365
    roles:
        counter: ROLE_RENTAL_COUNTER
        admin: ROLE_RENTAL_ADMIN
    pages:
        layout: base.html.twig
        per_page: 25
```

| Option | Default | What it does |
|---|---|---|
| `table_prefix` | `phil_equipment_rental_` | The prefix of the nine tables: 1 to 40 lowercase letters, digits or `_`. |
| `timezone` | `UTC` | The time zone of the counter: its hours, its calendar, the dates of its pages. |
| `counter_hours` | none | The service of the opening hours, a `Phil\Reservation\Contract\Availability`. Always open without it. |
| `hold_minutes` | `30` | How long a hold keeps its pieces, from 1 to 10,080 minutes. |
| `step` | `60` | The minutes between two starts proposed, from 30; it divides a day exactly. |
| `day_count` | `calendar` | How the billed days are counted: `calendar`, each day touched, or `twenty_four_hours`, each 24 hours started. |
| `deposit_holder` | none | The service that holds the deposits with a payment provider. Without it, they are written down by hand. |
| `renters` | none | The service that says who the renters are. Without it, there is no page "My rentals". |
| `keep_days` | `365` | The days a rental is kept once closed and settled, 30 at least. |
| `roles.counter` | `ROLE_RENTAL_COUNTER` | The role of the counter. |
| `roles.admin` | `ROLE_RENTAL_ADMIN` | The role of the equipment and the kits. |
| `pages.layout` | the bundle's own | The layout the pages extend: it defines the blocks `title` and `content`. |
| `pages.per_page` | `25` | The lines of a page of a list, 100 at most. |

Neither role includes the other: use `role_hierarchy` when an administrator also works at the counter.
