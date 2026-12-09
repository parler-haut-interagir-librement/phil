# Configuration

The bundle's configuration lives under `phil_commerce_quick_order`:

```yaml
# config/packages/phil_commerce_quick_order.yaml
phil_commerce_quick_order:
    store: doctrine
    connection: default
    gtin_index: App\Catalogue\GtinIndex
    max_lines: 500
    max_bytes: 65536
    max_lists: 100
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where the shopping lists are kept: `doctrine`, or `memory` for tests, emptied between requests. |
| `connection` | `default` | The Doctrine DBAL connection of the table. |
| `code_lookup` | `null` | A service implementing `CodeLookup`, in place of the catalogue's products. |
| `gtin_index` | `null` | A service implementing `GtinIndex`, through which the catalogue lookup finds GTINs and ISBNs; without it, only SKUs are found. |
| `max_lines` | `500` | The most lines one paste holds, 1 to 500; a longer paste is refused whole. |
| `max_bytes` | `65536` | The longest paste, 1 024 to 1 048 576 bytes; a longer paste is refused whole. |
| `max_lists` | `100` | The most shopping lists one owner keeps, 1 to 1 000. |
