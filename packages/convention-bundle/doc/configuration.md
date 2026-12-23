# Configuration

The bundle's configuration lives under `phil_convention`:

```yaml
# config/packages/phil_convention.yaml
phil_convention:
    store: doctrine
    connection: default
    clock: null
    lock_factory: lock.factory
    public_names: null
    commerce:
        tax_category: convention_seat
    calendar:
        tags: ['Convention', 'Tabletop games']
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where the programme is kept: `doctrine`, in the tables of the connection, or `memory`, for tests, emptied between requests. |
| `connection` | `default` | The Doctrine DBAL connection of the tables. |
| `clock` | `null` | The service of the PSR-20 clock that dates the sign-ups; `null` for the clock of Symfony. |
| `lock_factory` | `lock.factory` | The service of the `LockFactory` the sign-ups and the scheduling run under. It is required: `null` is refused, and the container does not build without the default one, which FrameworkBundle registers with `framework.lock`. Its store must be shared by every server. See [Several people at once](programme.md#several-people-at-once). |
| `public_names` | `null` | The service of a `PublicNames` that gives the game masters their name in the frab export; `null` lists none. See [The frab export](programme.md#the-frab-export). |
| `commerce.tax_category` | `convention_seat` | The tax category of a seat sold, which the tax rate resolver of `phil/commerce-bundle` maps to a rate. The seats are sold only when that bundle is registered. See [Paid sessions](programme.md#paid-sessions). |
| `calendar.enabled` | `true` | Registers `ProgrammeCalendar`, which publishes the sessions to `phil/calendar-bundle`; that bundle must then be registered. `calendar: false` turns it off. |
| `calendar.tags` | `[]` | The tags of the events published, those of the calendar's taxonomy when it has one. |

## In tests

```yaml
# config/packages/test/phil_convention.yaml
phil_convention:
    store: memory
```

The memory store is reset with the container's services, between the requests of a functional test.
