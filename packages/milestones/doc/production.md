# Production thresholds

`ProductionThreshold` is an item made only when enough orders come in before a deadline: a print-on-demand run, a
session that opens with enough learners, a group order.

```php
use Phil\Milestones\ProductionStatus;
use Phil\Milestones\ProductionThreshold;

$run = new ProductionThreshold('hardcover-run', 100, new DateTimeImmutable('2027-05-01 00:00', $zone));

$run->counts($order->placedAt);           // whether an order counts: strictly before the deadline
$run->status($orders, $clock->now());     // Open, Confirmed or Cancelled
$run->remaining($orders);                 // the orders still missing, 0 once confirmed
```

- The item identifier is a letter or digit, then up to 127 letters, digits, `_`, `.`, `:` or `-`, which fits a SKU, a
  number or a UUID.
- The minimum is 1 or more; a negative number of orders is refused with `InvalidMilestone`.
- The deadline is excluded: an order placed at the deadline does not count.
- `status()` is `Confirmed` as soon as the minimum is reached, even after the deadline; `Open` before the deadline
  below the minimum; `Cancelled` from the deadline on below the minimum.

The application counts the orders that count, charges them once confirmed, and cancels or refunds them once
cancelled. The values of `ProductionStatus` are stable, for a column or a translation key.
