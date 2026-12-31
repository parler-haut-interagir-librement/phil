# Configuration

Every option has a default. This is the whole of it, with one feed:

```yaml
phil_availability:
    manager_role: ROLE_AVAILABILITY_MANAGER
    self_service: true
    retention_days: 90
    layout: '@PhilAvailability/layout.html.twig'
    calendar: false
    table_prefix: phil_availability_
    holidays:
        almanac:
            enabled: false
            tags: ['holiday']
        feeds:
            quebec: { label: 'Québec', address: '%env(HOLIDAYS_QUEBEC)%' }
        refresh:
            time: '04:00'
            timezone: UTC
            retry_minutes: 60
```

| Option | What it does |
|---|---|
| `manager_role` | The role that manages every resource. |
| `self_service` | Whether a person records their own absences. When false, only the managers do. |
| `retention_days` | How long an absence that is over is kept, and a special date that is past: 1 to 3650 days. |
| `layout` | The template the pages extend. It defines the blocks `title` and `content`. |
| `calendar` | Shows the absences in `phil/calendar-bundle`, by the name of the resource alone. |
| `table_prefix` | The prefix of the four tables. Choose it before the first migration. |
| `holidays.almanac` | The dates of `phil/almanac-bundle` that have one of the `tags`; `almanac: true` keeps the tag `holiday`. The resource still has to follow this calendar, on its page. |
| `holidays.feeds` | The iCalendar feeds, by identifier: a lowercase letter, then lowercase letters, digits, `_` or `-`. |
| `holidays.refresh.time` | When the feeds are read each day, from 00:00 to 23:59, in `timezone`. |
| `holidays.refresh.timezone` | That of the time above, of the page of the holidays, and of the days of a feed whose times are in UTC. `UTC` by default: write yours, such as `America/Toronto`, or a holiday that such a feed writes from midnight to midnight can close the wrong days. |
| `holidays.refresh.retry_minutes` | How long after a failure a feed is read again: 5 to 1440 minutes. |

`holidays.feeds` needs `phil/calendar-import`, and `holidays.almanac` needs `phil/almanac-bundle`: the container says so
otherwise. The address of a feed lives here only, never in the database.

## The other bundles

`phil/booking-bundle` reads the absences and the holidays as soon as it is registered. To keep your own service, or none, set
the option yourself: yours wins.

```yaml
phil_booking:
    away_periods: ~
```
