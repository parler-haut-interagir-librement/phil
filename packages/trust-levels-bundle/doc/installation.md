# Installation

```sh
composer require phil/trust-levels-bundle
```

With Symfony Flex, the recipe registers the bundle, copies `config/packages/phil_trust_levels.yaml` — the default
ladder, every member evaluated each day, the key of the pseudonyms read from `TRUST_PSEUDONYMS_KEY` — and adds that
variable, empty, to `.env`. Put the key in `.env.local` or the secrets vault, at least 32 random bytes:

```sh
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
bin/console secrets:set TRUST_PSEUDONYMS_KEY
```

The `Pseudonyms` service refuses a key shorter than 32 bytes when it is first used. Without Flex, register the bundle
in `config/bundles.php`:

```php
Phil\TrustLevelsBundle\PhilTrustLevelsBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2 or later and Doctrine DBAL 4.6 or later. It installs
`phil/trust-levels`, `symfony/clock`, `symfony/config` and `symfony/dependency-injection`.

## Optional packages

Each part is wired when its package is installed, and left out otherwise:

| Package | What it brings |
|---|---|
| `doctrine/orm` | The two tables in the schema the ORM generates, so that `doctrine:migrations:diff` creates them |
| `symfony/lock` | One lock per member, so that two processes never change the same member at once |
| `symfony/messenger` | The messages `EvaluateMember` and `EvaluateAllMembers`, and their handlers |
| `symfony/scheduler` | The schedule `phil_trust_levels`, which evaluates every member periodically |
| `symfony/console` | The command `phil:trust-levels:evaluate` |
| `phil/moderation-bundle` | The members trusted to hide a content, given by their level |
| `phil/privacy-bundle` | A member's level, pins and pseudonyms in the export and the erasure of their data |
| `phil/notifications-bundle` | A notice to a member whose level rose or fell |

## The tables

With the default `doctrine` store, the bundle keeps its data in two tables of the `default` DBAL connection,
`phil_trust_member` and `phil_trust_pseudonym`. With doctrine/orm installed, generate the migration:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Without the ORM, create them from `TrustTables::configure()`, as [Storage](storage.md) shows.

## The activity

Evaluations need the application's measure of its members: implement `ActivitySourceInterface` and name the service
under `evaluation.activity_source`, as [Evaluations](evaluations.md) explains. Until then, levels change only by hand.
