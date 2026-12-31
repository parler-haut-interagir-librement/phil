# Equipment rental bundle

**Equipment rental in Symfony: rentals and stock locked together in your database, counter pages for handovers and returns, deposits and late fees.**

phil/equipment-rental-bundle is a Symfony bundle around
[phil/equipment-rental](https://github.com/parler-haut-interagir-librement/equipment-rental), which holds the rules, and
[phil/stockroom-bundle](https://github.com/parler-haut-interagir-librement/stockroom-bundle), which holds the pieces.

## Status

The stores are tested on SQLite, MySQL, MariaDB and PostgreSQL, and the pages through a kernel. No page was opened in a
browser yet, with a keyboard or a screen reader.

| Part | State |
|---|---|
| The rentals, the equipment and the kits in nine tables, locked with the stock | Implemented and tested |
| The pages of the counter, of the equipment and of the kits | Implemented and tested |
| The page of a person's own rentals, to read only | Implemented and tested |
| Deposits held by a payment provider or written down by hand | Implemented and tested |
| The accessories of a room of `phil/reservation-bundle` | Implemented and tested |
| The export and the erasure of `phil/privacy-bundle` | Implemented and tested |
| The commands for the tables, the holds and the retention | Implemented and tested |

A request made by the renter comes in the next version, and photos of the pieces come later: this one keeps a note.

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, the tables, the pages and the two scheduled commands. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Counter](doc/counter.md) | The pages, their roles, and what each gesture does. |
| [Storage](doc/storage.md) | The tables, the lock, and its limits. |
| [Integrations](doc/integrations.md) | Payment providers, rooms and their accessories. |
| [Privacy](doc/privacy.md) | What is kept of a person, its export, its erasure and its retention. |
| [Extension points](doc/extension-points.md) | The interfaces, the tag and the events. |
| [Testing](doc/testing.md) | The bundle's tests, and the servers its integration tests read. |
| [Reference](doc/reference.md) | The public classes, routes and commands. |

## Quick start

Rent two cameras for a day, in code:

```php
$rental = $rentalDesk->book(
    Selection::of('camera', 2),
    new Interval(new DateTimeImmutable('2027-01-05 09:00'), new DateTimeImmutable('2027-01-05 17:00')),
    'card-1042',
);
```

Or open `/rental/counter`, once the routes are [mounted](doc/installation.md).

## Requirements

PHP 8.5 or later with `intl`, and Symfony 8.2 or later. The rentals are kept on the Doctrine DBAL connection of
`phil/stockroom-bundle`: MySQL, MariaDB, PostgreSQL or SQLite.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See
[LICENSE](LICENSE).
