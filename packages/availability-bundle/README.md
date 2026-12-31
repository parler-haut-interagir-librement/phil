# phil/availability-bundle

[Français](README.fr.md)

**Absences, special hours and holidays of what people book in Symfony: new bookings refused with a public message, those
already made listed.**

phil/availability-bundle puts [phil/availability](https://github.com/parler-haut-interagir-librement/availability) in an application that already has
phil/reservation-bundle. A person, a room or a piece of equipment is away from one day to another. Every new reservation in
between is refused, wherever it comes from. The visitor reads a public note and the name of a replacement who is free. The
reservations already made stay, and a page lists those to move.

Its services are tested on SQLite, MySQL, MariaDB and PostgreSQL, and its pages through a kernel. No page was opened in
a browser yet, with a keyboard or a screen reader.

## Status

| Part | State |
|---|---|
| Absences respected by every new reservation, and those already made listed | Implemented and tested |
| Special dates: hours of their own, or closed | Implemented and tested |
| Holidays, from an iCalendar feed or from `phil/almanac-bundle` | Implemented and tested |
| The pages of a person and of a manager | Implemented and tested |
| The public message on the pages of `phil/booking-bundle` | Implemented and tested |
| Absences in the views of `phil/calendar-bundle` | Implemented and tested |
| Export and erasure, with `phil/privacy-bundle` | Implemented and tested |
| An absence of a part of the capacity only | Not in this version |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, tables, pages, scheduled tasks. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Usage](doc/usage.md) | Absences, replacements, special dates, holidays, and the limits of each. |
| [Privacy](doc/privacy.md) | Who reads what, how long it is kept, the export and the erasure. |
| [Extension points](doc/extension-points.md) | The ports, the events and the templates. |
| [Testing](doc/testing.md) | The bundle's tests, and yours. |
| [Reference](doc/reference.md) | The services, routes, commands and tables. |

## Quick start

```yaml
# config/packages/phil_availability.yaml
phil_availability:
    manager_role: ROLE_AVAILABILITY_MANAGER
    retention_days: 90
    holidays:
        feeds:
            quebec: { label: 'Québec', address: '%env(HOLIDAYS_QUEBEC)%' }
```

```yaml
# config/routes/phil_availability.yaml
phil_availability:
    resource: '@PhilAvailabilityBundle/config/routes.php'
    prefix: /absences
```

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

## Requirements

PHP 8.5 or later with `ext-mbstring`, Symfony 8.2 or later, the ORM of Doctrine, and `phil/reservation-bundle` 0.3 or later.
[Installation](doc/installation.md) names what the pages and the holidays need too.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
