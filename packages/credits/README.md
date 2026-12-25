# phil/credits

**The credits page of a work: contributors, MARC roles, order, works used and rights, as accessible HTML, EPUB, PDF and
schema.org metadata.**

phil/credits is a plain PHP library.

**A credit is not a licence.** The credit line of a photo, as its author asks for it, is kept apart from the terms of
its reuse. The credit is published even when nobody has confirmed the terms yet, and the editors find what remains to
ask.

**Roles that other software reads.** A role comes from the MARC vocabulary of the Library of Congress, which EPUB uses,
or has its own words, such as "Playtester". The library holds the roles in English and in French.

**The order you choose.** Groups and the names under them stay in the order they are given, as on a printed page.

**One source, four forms.** The same credits make an accessible HTML page, the metadata of an EPUB, the author of a PDF
and the schema.org properties of the page.

**AI is declared, never credited.** The page says what each part of the work owes to generative AI, from
`phil/creation-disclosure`. No role makes an AI an author.

The library stores nothing: the application keeps the credits as JSON beside the work.

## Status

**Alpha.** The package is complete and tested; its API may still change before 1.0.

| Part | State |
|---|---|
| Contributors, roles, groups and their order | Done |
| Works used, rights and terms to confirm | Done |
| The HTML page, in English and in French | Done |
| EPUB, PDF and schema.org | Done |
| The translators of `phil/translation-bundle` | Done |
| The stored form, in JSON | Done |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Writing credits](doc/writing.md) | Contributors, roles, groups, works used, rights and AI. |
| [Publishing credits](doc/publishing.md) | The HTML page, EPUB, PDF, schema.org and the stored form. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | Running the tests, and what they cover. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/credits
```

```php
use Phil\Credits\{Contributor, Credit, CreditGroup, Credits, Relator, Rights, StandardGroup, Terms};
use Phil\Credits\Export\HtmlCredits;

$credits = Credits::of(Rights::reserved('Ann Writer', 2027))
    ->withGroup(CreditGroup::standard(StandardGroup::Writing, [
        Credit::of(Contributor::person('Ann Writer', 'Writer, Ann'), [Relator::Author]),
    ]))
    ->withGroup(CreditGroup::standard(StandardGroup::Illustration, [
        Credit::of(Contributor::person('Léo Trait'), [Relator::Illustrator, Relator::Cartographer]),
    ]));

echo new HtmlCredits(Terms::forLocale('en'))->render($credits);
```

## Requirements

PHP 8.5 or later, with the JSON, mbstring and URI extensions; `phil/creation-disclosure` 0.1.1 and
`symfony/polyfill-intl-normalizer` 1.43.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See
[LICENSE](LICENSE).
