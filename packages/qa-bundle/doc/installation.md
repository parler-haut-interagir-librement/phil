# Installation

```sh
composer require phil/qa-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\QaBundle\PhilQaBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with `ext-mbstring`, Symfony 8.2 or later, and Doctrine ORM 3.8 or later for the
Doctrine store. It sorts with `phil/ranking`, which it requires.

## The tables

With Doctrine, the bundle adds its attribute mapping to the ORM and keeps three tables: `phil_qa_question`,
`phil_qa_answer` and `phil_qa_vote`. Generate the migration with Doctrine Migrations as for the application's own
entities.

## Who moderates

Out of the box, every member asks, answers and votes in every section, and only the members listed under
`moderators` moderate. An application with its own roles implements `QaPolicyInterface` and names it in `policy`; see
[Questions and answers](questions-and-answers.md#the-policy).

## Reputation

With `phil/reputation` installed, name its `Reputation` service in `reputation.service`: a vote recognizes the author of
the post as `helpful`, an accepted answer as `accepted`. See [Votes and reputation](votes-and-reputation.md).

```sh
composer require phil/reputation
```

```yaml
# config/packages/phil_qa.yaml
phil_qa:
    reputation:
        service: Phil\Reputation\Reputation
```

## Blocks

With `phil/user-blocks` installed, name its `UserBlocks` service in `user_blocks`: two members one of whom blocks the
other neither answer nor vote for each other's posts. See [Questions and answers](questions-and-answers.md#blocks).

## The scheduled work

Two methods of `QaMaintenance` belong in the application's scheduler: `refreshKeys()`, which keeps the Hot order of the
listings current, and `remindAcceptance()`, when `reminder_days` is set. See
[Questions and answers](questions-and-answers.md#the-scheduled-work).
