# Configuration

The bundle's configuration lives under `phil_trade_in`:

```yaml
# config/packages/phil_trade_in.yaml
phil_trade_in:
    store: doctrine
    connection: default
    credit_bonus_percent: '25'
    quote_validity_days: 14
    identity_required: cash
    stock: App\TradeIn\UsedStock
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where trade-ins and the buylist are kept: `doctrine`, or `memory` for tests. |
| `connection` | `default` | The Doctrine DBAL connection of the tables; on the one of phil/commerce-stored-value-bundle, the credit and the payment are committed together. |
| `credit_bonus_percent` | `'0'` | The share added to the cash price when the seller takes store credit, a decimal percentage from `'0'` to `'100'` with at most two decimals. The bonus is rounded down to the minor unit. A value out of range is refused when the container is built. |
| `quote_validity_days` | `14` | The days, 0 to 365, during which an inspection keeps the quoted prices. |
| `identity_required` | `cash` | When the seller's identity is checked: `cash`, before a cash payment only, or `always`, before any payment, as some laws on second-hand dealers ask. Cash is never paid without it. |
| `stock` | `null` | The service, a `TradedInStock`, that takes the items of a paid trade-in into stock; none is called until it is named. |
