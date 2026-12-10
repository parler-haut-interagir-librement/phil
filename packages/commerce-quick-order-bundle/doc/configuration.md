# Configuration

The bundle's configuration lives under `phil_commerce_quick_order`:

```yaml
# config/packages/phil_commerce_quick_order.yaml
phil_commerce_quick_order:
    store: doctrine
    connection: default
    max_lines: 500
    max_bytes: 65536
    max_lists: 100
    rate_limits:
        paste: phil_commerce_quick_order.paste
        scan: phil_commerce_quick_order.scan
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where the shopping lists are kept: `doctrine`, or `memory` for tests, emptied between requests. |
| `connection` | `default` | The Doctrine DBAL connection of the table. |
| `code_lookup` | `null` | A service implementing `CodeLookup`, in place of the catalogue's products. |
| `gtin_index` | `null` | A service implementing `GtinIndex`, through which the catalogue lookup finds GTINs and ISBNs; by default the `GtinIndex` service, which `phil/commerce-catalog-bundle` declares; without either, only SKUs are found. |
| `max_lines` | `500` | The most lines one paste holds, 1 to 500; a longer paste is refused whole. |
| `max_bytes` | `65536` | The longest paste, 1 024 to 1 048 576 bytes; a longer paste is refused whole. |
| `max_lists` | `100` | The most shopping lists one owner keeps, 1 to 1 000. |
| `rate_limits.paste` | `phil_commerce_quick_order.paste` | The limiter of `phil/rate-limit-bundle` each paste counts against, previewed or applied, one per line; by default the bundle's own, 30 pastes of 500 lines a minute; `null` counts nothing. |
| `rate_limits.scan` | `phil_commerce_quick_order.scan` | The limiter each scan counts against; by default the bundle's own, 120 scans a minute; `null` counts nothing. |

A limiter named in `rate_limits` needs `PhilRateLimitBundle` registered, and must be one it declares: the container
build stops otherwise. The [installation](installation.md#rate-limits) page tells how to tune the bundle's limiters.
