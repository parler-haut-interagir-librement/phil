# Configuration

The bundle's configuration lives under `phil_commerce_payment_plans`:

```yaml
# config/packages/phil_commerce_payment_plans.yaml
phil_commerce_payment_plans:
    enabled: true
    store: doctrine
    connection: default
    plans:
        three_months:
            instalments: 3
            interval: P1M
            currency: CAD
            minimum: '150.00'
            deadline: '2027-06-30'
            grace_days: 7
        fortnightly:
            instalments: 4
            interval: P2W
            currency: CAD
            minimum: '60.00'
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where the plans are kept: `doctrine`, in two tables through DBAL, or `memory`, for tests. |
| `connection` | `default` | The DBAL connection of the tables. |
| `plans` | none | The terms offered at checkout, by name: lowercase letters, digits, `_` and `-`. |

Each terms:

| Option | Default | What it does |
|---|---|---|
| `instalments` | required | How many instalments, 2 to 24, the first paid at checkout. |
| `interval` | `P1M` | The time between two instalments: one ISO 8601 unit of days, weeks, months or years, such as `P1M` or `P2W`. A plan spans ten years at most. |
| `currency` | required | The ISO 4217 code of the orders offered the plan. |
| `minimum` | `0` | The smallest order total offered the plan, taxes and shipping included, as a decimal. |
| `deadline` | none | The latest any instalment may fall. A date alone is the end of that day. As it nears, fewer instalments are offered; once fewer than two fit, the plan is not offered. |
| `grace_days` | `7` | How many days, 0 to 60, after its due date a declined instalment may still be paid before the plan defaults. |

Terms the configuration gets wrong — an interval of hours, a minimum that is not an amount, a deadline that is not a
date — stop the container from building. A change to the terms reaches only the orders placed after it: a plan keeps
the schedule and the correction period it opened with.
