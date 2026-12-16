# Configuration

The bundle's configuration lives under `phil_timezone_display`:

```yaml
# config/packages/phil_timezone_display.yaml
phil_timezone_display:
    site_time_zone: America/Toronto
    date_style: medium
    time_style: short
    store: doctrine
    connection: default
    accounts: ~
    current_account: ~
    offer: true
    privacy: true
```

| Option | Default | What it does |
|---|---|---|
| `site_time_zone` | `UTC` | The zone a time is written in for a visitor whose account has none and outside an event. An IANA name, exactly as the tz database writes it: an offset, an abbreviation or another case is refused. |
| `date_style` | `medium` | How much of the date to write: `full`, `long`, `medium`, `short` or `none`, as `Intl.DateTimeFormat` names its `dateStyle`, so that the browser rewrites it with the same length. |
| `time_style` | `short` | How much of the time to write, with the same values. |
| `store` | `doctrine` | Where the accounts' zones are kept: `doctrine`, or `memory` for tests. |
| `connection` | `default` | The Doctrine DBAL connection of the table. |
| `accounts` | `null` | The application's service implementing `AccountTimeZoneStoreInterface`, in place of `store`. |
| `current_account` | `null` | The service implementing `CurrentAccountInterface`; the Symfony user's identifier when null. |
| `offer` | `true` | The form that offers the browser's zone, and its answer; `false` registers neither. |
| `privacy` | `true` | Answers the export and the erasure of phil/privacy-bundle, when it is installed. |
