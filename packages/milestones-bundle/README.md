# phil/milestones-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/milestones-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/milestones-bundle)

**Show supporters how close a goal is and unlock its milestones exactly once, counted from your Symfony events:
Doctrine under a lock, Messenger, Twig bar.**

phil/milestones-bundle brings the goals of [`phil/milestones`](https://packagist.org/packages/phil/milestones)
to a Symfony application. A goal counts an amount, people, the days from its start, or a value entered by hand; its
milestones unlock on their own when the counter reaches them, or by the administration. The bundle keeps each goal's
counter and unlocks in one database row, changes them under that row's lock so that two counts at once both count and
a milestone unlocks once, and sends an event for each unlock. The library alone suits an application without Symfony.

## Features

- Goals defined in the configuration, checked when the container builds: a goal defined wrong never reaches a request.
- The application's own events counted toward the goals by configuration alone, each by a fixed step or by what the
  event says through `CountsTowardGoalsInterface` (an order's amount, a refund taken back).
- A Messenger message, `CountTowardGoal`, that holds the goal's identifier and the count only, to count from a worker.
- `add()`, `set()`, `unlock()`, `revoke()`, `close()` and `refresh()` on the `Milestones` service, each under the
  goal's lock; the events `MilestoneUnlocked`, `MilestoneRevoked` and `GoalClosed` go out once the change is saved.
- Goals that count days read their counter from the clock; `phil:milestones:advance` unlocks the days come.
- Console commands to show a goal, set its counter, unlock or revoke a milestone, and close it.
- Twig functions and an accessible progress bar template, `<progress>` with its label, that the application overrides.
- No personal data: a goal holds a counter and unlock dates, never who counted.

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, and the table to create. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Goals and counting](doc/goals.md) | Counting from events, messages and code; unlocks, revokes, closing; the lock and the events. |
| [Console commands](doc/commands.md) | Showing, setting, unlocking, closing and advancing goals. |
| [Twig](doc/twig.md) | The functions and the progress bar template. |
| [Extension points](doc/extension-points.md) | The services to replace, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests and benchmark. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\MilestonesBundle\PhilMilestonesBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_milestones.yaml
phil_milestones:
    goals:
        members:
            counter: people
            milestones:
                - { id: first-hundred, threshold: 100, label: 'A hundred members' }
                - { id: bonus-chapter, threshold: 500, unlock: by_administration }
            count:
                - { event: App\Event\MemberJoined }
```

```twig
{{ milestones_bar('members', {title: 'Our members'}) }}
```

## Requirements

PHP 8.5 or later, Symfony 8.2 or later, and Doctrine DBAL 4.6 or later. Messenger and TwigBundle are optional.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
