# phil/easy-read-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/easy-read-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/easy-read-bundle)

**phil/easy-read in Symfony: versions kept in Doctrine, forms to write and review them, and the validated version
shown beside its source in Twig.**

phil/easy-read-bundle brings the plain-language and easy-read versions of `phil/easy-read` into a Symfony application:

- the `EasyRead` service, with the rules of its checker, their limits and the approvals of readers an easy-read version
  needs set in the configuration; the passive voice stays out of the default rules, since it also finds the French
  verbs of motion that take "être";
- the versions and their reviews in two Doctrine DBAL tables, which keep **one validated version per content item,
  level and locale** under a unique index, whatever process saves it;
- four forms: the draft, with its audience and the barriers between them and the source, the revision, the
  justifications of what the rules still find, and the review;
- `phil_easy_read_current()` and the template `@PhilEasyRead/version.html.twig`, which show the validated version
  beside its source, in its language, with the easy-to-read logo only where the version may carry it;
- the export and the erasure of `phil/privacy-bundle`, which take a member's name off the versions and keep the text.

The library alone suits an application without Symfony.

## Status

| Part | State |
|---|---|
| `PhilEasyReadBundle` and its configuration `phil_easy_read`: rules, limits, approvals of readers, locales | Implemented and tested |
| Doctrine store: two tables, one validated version per content item, level and locale, on MySQL, PostgreSQL and SQLite | Implemented and tested |
| Forms of the draft, the revision, the justifications and the review, with the bounds of the library on each field | Implemented and tested |
| The validated version beside its source in Twig, its logo, every word translated in English and in French | Implemented and tested |
| Export and erasure of `phil/privacy-bundle` | Implemented and tested |
| Flex recipe | Implemented and tested |
| Drafts by `phil/ai-bundle`, declared by `phil/creation-disclosure` | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the tables and the optional packages. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Writing and showing versions](doc/usage.md) | The forms in a controller, the version beside its source, a member's data. |
| [Extension points](doc/extension-points.md) | The services to replace, the rules to add, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, the servers its integration tests read, and testing code that uses versions. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```sh
composer require phil/easy-read-bundle
bin/console doctrine:migrations:diff
```

```twig
{% set easy = phil_easy_read_current('page', page.id, 'easy-read', app.request.locale, page.revision) %}
{% if easy is not null %}
    {{ include('@PhilEasyRead/version.html.twig', {version: easy}) }}
{% endif %}
```

## Requirements

PHP 8.5 or later, Symfony 8.2.2 or later and Doctrine DBAL 4.6 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
