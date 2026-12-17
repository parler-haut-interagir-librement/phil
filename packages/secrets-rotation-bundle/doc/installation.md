# Installation

```sh
composer require phil/secrets-rotation-bundle
```

Then register the bundle in `config/bundles.php`, unless Symfony Flex did:

```php
Phil\SecretsRotationBundle\PhilSecretsRotationBundle::class => ['all' => true],
```

The bundle needs PHP 8.5 or later with `ext-sodium`, Symfony 8.2 and the `clock` service of FrameworkBundle.
`symfony/console` brings the commands, `symfony/scheduler` the daily advance.

## The first secret

Declare each secret once, with its retirement policy: the life of the longest token its previous key signed, for a
signing key; `after_rewrap` for a key that encrypts; `forever` for a keyed lookup list.

```yaml
# config/packages/phil_secrets_rotation.yaml
phil_secrets_rotation:
    secrets:
        remember-me:
            retirement: after
            retirement_window: P90D
            max_age: P30D
            propagation: PT10M
            impact: 'Members signed in by a cookie older than 90 days sign in again.'
```

Then initialize the rings, at each deployment, before the application reads them:

```sh
bin/console phil:secrets-rotation:advance
```

The rings are kept in `var/secrets-rotation/`, one file per secret readable by its owner only, in a directory the
bundle creates for its owner only. Every instance must read the same rings: on several servers, put the directory on a
shared volume, or give the bundle a store of the application's own ([extension points](extension-points.md)). Keep it
out of the web root, and out of backups that others read.

## The daily advance

With `symfony/scheduler`, the schedule `phil_secrets_rotation` sends `AdvanceSecrets` once a day; run its transport
with the others:

```sh
bin/console messenger:consume scheduler_phil_secrets_rotation
```

The schedule is stateful and runs only the last missed run after a stop. Without the Scheduler, run
`phil:secrets-rotation:advance` once a day from a cron instead. `schedule: false` leaves the schedule out.
