# phil/editorial-calendar-bundle

**An editorial calendar for Symfony: ideas to published pages by day, week or month, batches that go out whole or not at all, and private iCalendar feeds.**

phil/editorial-calendar-bundle is the Symfony bundle of `phil/editorial-calendar`. A team sees what is coming by day,
week or month, plans an idea before its content exists, takes it to ready and scheduled, and moves it to another day
from its page or by dragging it. Empty days, repeated contents and items that are not ready stand out.

**A batch goes out whole or not at all**: the contents and the calendar change in one transaction, at the moment of the
batch or by hand.

The bundle does not know what publishing means for your contents: a service of yours does it, or the handlers of
`phil/scheduled-transitions-bundle`. Without one, the calendar only records what people publish.

**Written, not tested yet.** The code is complete for its first version; its tests are still to be written.

## Status

| Part | State |
|---|---|
| The calendar by day, week and month, its filters and its review, without JavaScript | Written, not tested |
| Items: from an idea without content to published, moved by a form or by dragging | Written, not tested |
| Batches published whole or not at all, by hand or at their moment | Written, not tested |
| The command that publishes what is due, with its attempts | Written, not tested |
| The transitions of `phil/scheduled-transitions-bundle`, shown and used to publish | Written, not tested |
| Secret iCalendar addresses, one per account | Written, not tested |
| Export and erasure with `phil/privacy-bundle` | Written, not tested |
| Comments of the team on an item | Not written |
| Reminders to the authors | Not written: listen to the events |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the tables, the pages, the command. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Planning](doc/planning.md) | The pages, the rights, items, batches, time zones. |
| [Publishing](doc/publishing.md) | The publisher, by hand and at the moment, failures. |
| [Subscribing](doc/subscribing.md) | The secret iCalendar addresses. |
| [Privacy](doc/privacy.md) | What is kept, export and erasure. |
| [Extension points](doc/extension-points.md) | The ports, the events, the templates. |
| [Testing](doc/testing.md) | The bundle's tests, and yours. |
| [Reference](doc/reference.md) | Every public class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\EditorialCalendarBundle\PhilEditorialCalendarBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_editorial_calendar.yaml
phil_editorial_calendar:
    time_zone: America/Toronto
```

```yaml
# config/routes/phil_editorial_calendar.yaml
phil_editorial_calendar:
    resource: '@PhilEditorialCalendarBundle/config/routes.php'
    prefix: /admin/calendar
```

```php
use Phil\EditorialCalendarBundle\Application\EditorialPlanner;
use Phil\EditorialCalendarBundle\Application\ItemInput;

// $planner is the service EditorialPlanner.
$item = $planner->plan(new ItemInput('Ten years of the library', 'en', (string) $user->id, 'article:42', new DateTimeImmutable('2027-03-01 09:00')));
```

Then let a voter grant `PHIL_EDITORIAL_VIEW`, `PHIL_EDITORIAL_PLAN` and `PHIL_EDITORIAL_PUBLISH`: without one, nobody
sees the calendar.

## Requirements

PHP 8.5 or later with `ext-mbstring` and `ext-sodium`, Symfony 8.2 or later, and Doctrine ORM 3.8 or
later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
