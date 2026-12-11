# Configuration

The bundle's configuration lives under `phil_coupons`:

```yaml
# config/packages/phil_coupons.yaml
phil_coupons:
    enabled: true
    store: doctrine
    connection: default
    link_parameter: coupon
    sender: null
    next_order:
        offer: thank-you
        valid_days: 90
        prefix: MERCI
        length: 10
        send: true
    notifications:
        enabled: true
        route: app_shop
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where the offers, codes and uses are kept: `doctrine`, in four tables, or `memory`, for tests. |
| `connection` | `default` | The Doctrine DBAL connection of the tables. |
| `link_parameter` | `coupon` | The query parameter of a link that opens the shop with a code applied; `null` reads no link. |
| `sender` | `null` | The service, a `CouponSender`, that sends a code to its recipient in place of the notifications; `null` sends through `phil/notifications-bundle` when it is registered, and sends nothing without it. |
| `next_order.offer` | `null` | The offer the next-order coupon gives; `null` issues none. |
| `next_order.valid_days` | `90` | How many days a next-order coupon stays open, 1 or more. |
| `next_order.prefix` | `''` | Letters and digits put before its code, up to 16. |
| `next_order.length` | `10` | How many random characters follow the prefix, 4 to 32, the prefix and them 32 at most. |
| `next_order.send` | `true` | Whether the coupon issued at an order `phil/commerce-bundle` says is paid is sent to its customer; a guest's is never sent. |
| `notifications.enabled` | `true` | Sends the codes as notifications of `phil/notifications-bundle`, when it is registered; `false` leaves it alone. |
| `notifications.route` | `null` | The route of the page a notified code links to, with the code in `link_parameter`; `null` links nowhere. |
