# Configuration

The bundle's configuration lives under `phil_series`:

```yaml
# config/packages/phil_series.yaml
phil_series:
    enabled: true
    store: doctrine
    entity_manager: default
    target_types: [article, lesson, episode]
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where the series are kept: `doctrine`, or `memory` for tests. |
| `entity_manager` | `default` | The Doctrine entity manager of the tables. |
| `target_types` | `[]` | The target types put in series, each 1 to 64 lowercase ASCII letters, digits, `.`, `_` or `-`, starting with a letter; every type when empty. |

The bounds of a series are fixed: 10,000 entries and 100 seasons at most, a cadence and a drip interval from one hour to
366 days. The cadence and the way entries open are set on each series, as [Series and entries](series-and-entries.md)
explains.
