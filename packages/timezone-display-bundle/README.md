# phil/timezone-display-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/timezone-display-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/timezone-display-bundle)

**Show each visitor a time in their own zone in Symfony: Twig functions for the `<time>` element, the browser's zone
offered by a form, the account's zone kept in Doctrine.**

phil/timezone-display-bundle brings `phil/timezone-display` into a Symfony application. A template writes
`{{ phil_local_time(message.postedAt) }}` or `{{ phil_event_time(game.startsAt, game.venueZone) }}`: the server writes the
time in the zone it knows — the account's, else the event's, else the site's — inside a `<time>` element, and the
library's Stimulus controller rewrites it in the browser's own zone. For an event held at a venue, the venue's time
stays and the visitor's is added beside it when it differs: "7:00 PM EST in Toronto, 1:00 AM GMT+1 for you".

An account without a zone sees `{{ phil_time_zone_offer() }}`: a form, hidden until the browser fills in its zone,
that asks whether to keep it. Nothing reaches the server until the visitor answers; "yes" saves the zone on the account,
"no" is remembered so that they are not asked again. The zone is never guessed from an IP address.

The accounts' zones live in one Doctrine DBAL table, added to the schema the ORM generates, or in the application's own
store. With phil/privacy-bundle installed, an account's zone answers its access request, and its erasure deletes it.

Every service holds no state between requests and runs in a worker.

## Status

| Part | State |
|---|---|
| `PhilTimezoneDisplayBundle` and its configuration `phil_timezone_display` | Implemented and tested |
| The Twig functions `phil_local_time`, `phil_event_time`, `phil_displayed_time` and `phil_time_zone` | Implemented and tested |
| The offer of the browser's zone: `phil_time_zone_offer()`, its form and its answer behind a CSRF token | Implemented and tested |
| The account's zone: the Symfony user's, read once per request, in a Doctrine DBAL table or the application's store | Implemented and tested |
| Export and erasure of an account's zone through phil/privacy-bundle | Implemented and tested |
| The Flex recipe: the bundle, its configuration, its route | Implemented and tested |
| The store on MySQL 8.4 and PostgreSQL 17 | Implemented and tested |
| A field of the account's settings to change the zone after the offer | Planned |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the table, the route and the Stimulus controllers. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Usage](doc/usage.md) | The Twig functions, the offer and its answer, the account's zone. |
| [Extension points](doc/extension-points.md) | The services to replace, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and the servers its integration tests read. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```sh
composer require phil/timezone-display-bundle
```

The Flex recipe registers the bundle, writes `config/packages/phil_timezone_display.yaml` and mounts the answer to the
offer under `/time-zone`. Set the site's zone:

```yaml
# config/packages/phil_timezone_display.yaml
phil_timezone_display:
    site_time_zone: America/Toronto
```

Then, in a template:

```twig
<p>Posted {{ phil_local_time(message.postedAt) }}</p>
<p>Starts {{ phil_event_time(game.startsAt, 'America/Toronto') }}</p>
{{ phil_time_zone_offer() }}
```

## Requirements

PHP 8.5 or later, with the `intl` extension, Symfony 8.2.2 or later, Twig 3.32.1 or later and Doctrine DBAL 4.6 or
later. The templates need the translator of FrameworkBundle, and the offer its CSRF protection. symfony/security-bundle
names the account; without it, every visitor sees the site's or the event's zone. doctrine/orm and phil/privacy-bundle
are optional: each part is wired when its package is installed.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
