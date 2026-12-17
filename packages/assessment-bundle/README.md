# phil/assessment-bundle

**Quizzes and exams in Symfony: quiz screens, stored attempts and question bank administration, on top of
phil/assessment.**

phil/assessment-bundle brings phil/assessment to a Symfony application. It stores the **versioned bank**, the
**assessments** with the **accommodations** of their people, and the **attempts** through Doctrine DBAL, its tables
added to the schema the ORM generates, so that `doctrine:migrations:diff` writes their migration. A write of an attempt
is made over the revision read: two requests that change the same attempt at once never overwrite each other.

The **attempt screens** are plain Twig forms that work without JavaScript, keyboard first, with the classes of the PHIL
UX kit. The **deadline is the server's**: every answer is checked against it, an attempt read after it is closed at it,
and the Stimulus timer counts it down where it is shown, said aloud only at 10, 5 and 1 minutes and at the end, through a
status region of its own. The **expected answers never reach the browser** before an answer is final: the screens get
what a question shows, and its solution only once the attempt ended or its tries are used. Each form carries a CSRF
token.

**Voters** decide who takes an assessment, who answers an attempt — its person only —, who sees its results — its person
once it ended, or a marker —, who marks and who manages the bank. The **markers' pages** list the ended attempts with
the facility and the discrimination of each question, and mark the essays by hand. The **administration** lists the
versions of the questions, imports a document of the exchange format, previews then imports a CSV file of questions
through phil/import-wizard with the refused rows to correct, and gives a person extra time or extra tries.

A person's attempts and accommodations are **exported and erased** through the contracts of phil/privacy-bundle. A
Flex recipe registers the bundle, its configuration and its routes.

## Status

| Part | State |
|---|---|
| The tables, the schema listener, the repositories with their revisions | Implemented and tested |
| The attempt screens, the server's deadline and the Stimulus timer | Implemented and tested |
| The voters, the CSRF tokens, the expected answers kept from the browser | Implemented and tested |
| The markers' pages, the statistics, the essays marked by hand | Implemented and tested |
| The administration: versions, document import, CSV preview and import, accommodations | Implemented and tested |
| The export and the erasure of phil/privacy-bundle, the command `phil:assessment:import` | Implemented and tested |
| The Flex recipe | Prepared in `recipe/0.1` |
| A browser test of the screens at 375 pixels, with axe-core | Written; skipped where no Chrome session starts |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, the recipe, Security, the migration and a first assessment. |
| [Configuration](doc/configuration.md) | Every option, and the roles. |
| [Attempt screens](doc/attempt-screens.md) | The pages of an attempt, the layout, the deadline, the timer, accessibility and what reaches the browser. |
| [Marking and administration](doc/marking-and-administration.md) | The markers' pages, the bank, the imports and the accommodations. |
| [Storage and privacy](doc/storage-and-privacy.md) | The tables, the revisions, the migration, and the export and erasure of a person's data. |
| [Extension points](doc/extension-points.md) | The services an application replaces, and what is stable. |
| [Testing](doc/testing.md) | The tests, the application they run in, the JavaScript tests and the browser test. |
| [Reference](doc/reference.md) | Every public type and route, with its role. |

## Quick start

```sh
composer require phil/assessment-bundle
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
php bin/console phil:assessment:import questions.json
```

## Requirements

PHP 8.5 or later, Symfony 8.2.2 with FrameworkBundle, SecurityBundle and TwigBundle, Doctrine DBAL 4.6, and the CSRF
protection of Symfony turned on.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
