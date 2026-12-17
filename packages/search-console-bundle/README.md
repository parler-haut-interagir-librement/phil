# phil/search-console-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/search-console-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/search-console-bundle)

**Copy Google Search Console figures into your database each day with Symfony: credentials per property, Scheduler
runs, provisional days replaced, dashboard widgets.**

phil/search-console-bundle integrates `phil/search-console` with Symfony. Google keeps sixteen months of Search
Console figures and answers each request against a quota: the bundle **copies** them into the application's database,
day by day, so that a dashboard reads its own tables and the history outlives Google's.

Each **property** of the configuration — a domain property, `sc-domain:example.com`, or an address prefix — carries its
own **credentials**: the JSON key of a Google Cloud service account the site owner added as a user, a person's refresh
token, or a token provider of the application for consents it stores itself. The keys come from environment variables
or secrets, and are read only when a copy needs them.

A **copy** reads, for each type of search, the days from the one after the latest final day held — or the days of the
first copy — to yesterday, Search Console's day on the Pacific coast. It keeps the totals of each day, read grouped by
day alone so that they count the rare queries Google leaves out, and the detailed rows of the dimensions configured —
query and page by default —, their keys exactly as Google gave them. The latest days are **provisional**: they are
kept, marked, and replaced at the next copy; a final day is never read again. Symfony Scheduler runs the copy each day
in a Messenger worker, and `phil:search-console:copy` runs it at once.

When `phil/reporting-bundle` is installed, each property gives its dashboards four **metrics** — clicks, impressions,
click rate and average position over the period — and a **series** of clicks and impressions day by day, read from the
copied figures, never from Google.

The consent screen of OAuth, the inspection of addresses and the sitemaps stay with the application, which calls the
library's client the bundle builds for each property.

## Status

| Part | State |
|---|---|
| `PhilSearchConsoleBundle` and its configuration `phil_search_console` | Implemented and tested |
| Credentials per property: service account, refresh token or the application's token provider | Implemented and tested |
| `DailyCopy`: days since the latest final day, provisional days replaced, totals and detailed rows, rows cut at the limit | Implemented and tested |
| The figures in Doctrine DBAL (two tables, added to the ORM's schema) or in memory; `forget()` of a property | Implemented and tested |
| The schedule `phil_search_console` of Symfony Scheduler, the handler of `CopySearchConsole`, `phil:search-console:copy` | Implemented and tested |
| The metrics and series of each property for `phil/reporting-bundle` | Implemented and tested |
| The OAuth consent screen and the encrypted storage of refresh tokens; a Bing Webmaster Tools adapter | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the tables. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Copying the figures](doc/copying.md) | What a copy reads and keeps, provisional days, the schedule, the command and the widgets. |
| [Extension points](doc/extension-points.md) | The services to replace, the tags to add to, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\SearchConsoleBundle\PhilSearchConsoleBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_search_console.yaml
phil_search_console:
    properties:
        site:
            site_url: 'sc-domain:example.com'
            service_account:
                key: '%env(file:SEARCH_CONSOLE_KEY_FILE)%'
```

```sh
bin/console doctrine:migrations:diff            # the two tables of the figures
bin/console phil:search-console:copy            # the first copy, now
bin/console messenger:consume scheduler_phil_search_console   # then each day
```

## Requirements

PHP 8.5 or later, and Symfony 8.2 or later with Doctrine DBAL 4. Symfony Messenger and Scheduler run the daily copy,
Symfony Console the command, and `phil/reporting-bundle` shows the widgets, each when it is installed.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
