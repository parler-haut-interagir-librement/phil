# Configuration

Every option of `phil_lodging`, with its default:

```yaml
# config/packages/phil_lodging.yaml
phil_lodging:
    enabled: true
    store: doctrine
    connection: default
    table_prefix: phil_lodging_
    inventory: Phil\LodgingBundle\Infrastructure\Memory\InMemoryRoomInventory
    needs: []
    roommates: 3
    purge:
        after_days: 30
        schedule:
            enabled: false
            every: 1 day
            time: '04:00'
    privacy:
        enabled: true
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where the events, stays and beds are kept: `doctrine`, or `memory` for tests. |
| `connection` | `default` | The Doctrine DBAL connection of the tables. |
| `table_prefix` | `phil_lodging_` | The prefix of the three tables: a lowercase letter, then up to 39 lowercase letters, digits or `_`. |
| `inventory` | an empty inventory | The service implementing `RoomInventory`. |
| `needs` | `[]` | The needs a stay may declare, among `no_upper_bunk`, `ground_floor`, `step_free`, `private_bathroom` and `quiet`. None by default: each is asked on purpose. |
| `roommates` | `3` | How many guests a stay may ask to room with, 0 to 10; 0 asks for none. |
| `purge.after_days` | `30` | The days after the last day of an event its stays and beds are purged; 0 purges them the day after. |
| `purge.schedule.enabled` | `false` | Adds the schedule `phil_lodging` of symfony/scheduler, which sends the purge. |
| `purge.schedule.every` | `1 day` | The period of the purge, a positive relative time. |
| `purge.schedule.time` | `04:00` | The UTC time of day, `HH:MM`, the first run starts at. |
| `privacy.enabled` | `true` | With phil/privacy-bundle and the `doctrine` store, answers its export and erasure. |

A wrong value stops the build of the container with the reason.

The command `phil:lodging:purge`, with symfony/console, and the handler of the message `PurgeEndedEvents`, with
symfony/messenger, are registered whatever the schedule: a cron job may run the command instead.
