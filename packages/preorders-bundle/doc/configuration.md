# Configuration

```yaml
# config/packages/phil_preorders.yaml
phil_preorders:
    enabled: true
    store: doctrine
    connection: default
    stock_commitment: on_balance
    notice_period: P7D
    reminder_interval: P7D
    reminder_lead: P14D
    notice_retry: PT1H
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services. |
| `store` | `doctrine` | Where the releases and pre-orders are kept: `doctrine`, or `memory` for tests. |
| `connection` | `default` | The Doctrine DBAL connection of the tables. It is the one of the default entity manager, which keeps the deferred sales: on another, a pre-order and its sale are not written together. |
| `stock_commitment` | `on_balance` | When a pre-order holds its stock: `on_order`, once placed, or `on_balance`, once paid in full. |
| `notice_period` | `P7D` | How long after the release notice is confirmed the balance is called, an ISO 8601 duration: a week by default, for the buyer to withdraw before being charged; `PT0S` at the next batch. |
| `reminder_interval` | `P7D` | The least time between two reminders of the lock to a buyer, counted from the placement, an ISO 8601 duration; it is positive. |
| `reminder_lead` | `P14D` | How long before the lock the reminders start, an ISO 8601 duration. |
| `notice_retry` | `PT1H` | How long a release notice, or a pre-order billed, lapsed or cancelled, waits to be confirmed before the application is told again, an ISO 8601 duration; it is positive. |

The deposit is not configured: it is given with each pre-order, as a `Deposit` of phil/commerce-bundle
(`Deposit::none()`, `Deposit::share(2_000)` for 20 %).
