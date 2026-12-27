# phil/content-expiry

**Content that signals its age or expires on a date, as an editorial rule.**

phil/content-expiry is a plain PHP library for a site on `phil/content-bundle`. A rule per kind of content says when an
old page tells its readers so, how often someone must verify it, and what becomes of it at its expiry date.

- **Age.** Past a delay, readers are told that a content is old and may be out of date.
- **Verification.** A person answers for a content and attests that it is still right. They are reminded before their
  verification lapses, and once it has.
- **Expiry.** At its date, a content is marked, taken offline, moved to another section, or goes through a transition of
  the application.
- **Embargo.** A content stays hidden from the public until its date, when it is published. An editor sees in advance what
  the public sees just before and at each date.

**Each language is verified on its own.** Verifying the French text says nothing of its translation, which keeps its own
date.

**A planned publication whose page was deleted is closed, with its reason**, so that the team knows why it never came.

## Status

**Written, not tested yet.** The package is not released before its tests.

| Part | State |
|---|---|
| Rules, age and status of a content | Written |
| Verification by language, reminders | Written |
| Embargo, expiry, dated preview | Written |
| Schedule on `phil/scheduled-transitions-bundle`, closure of deleted contents | Written |
| Stores in memory and on Doctrine DBAL | Written |
| Audit trail, console command | Written |
| Twig templates, English and French texts | Written |
| Tests | To be written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, services, templates and translations. |
| [Rules and status](doc/rules.md) | The rule of a kind, the age, the status of a content. |
| [Verification](doc/reviews.md) | Reviewers, attesting each language, reminders, personal data. |
| [Embargo and expiry](doc/dates.md) | The two dates, the actions, what the public sees, deleted contents. |
| [Twig](doc/twig.md) | The templates and what their forms send. |
| [Storage](doc/storage.md) | The table and its migration. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The state of the tests. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/content-expiry
```

```php
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;

$page = Publication::of(ContentReference::of('article', '42'), 'en');

// Expires at the end of the year, and is taken offline then.
$planner->expireAt($actor, $page, new DateTimeImmutable('2027-01-01 00:00', new DateTimeZone('America/Toronto')), 'unpublish');

$state = $freshness->of($page);
echo $state->status->value; // "current"
```

## Requirements

PHP 8.5 or later, and `phil/content-bundle`. `phil/scheduled-transitions-bundle` applies the dates; Twig and Symfony's
translator draw the templates.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
