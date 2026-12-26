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

Then initialize the rings, once, by hand, before the application reads them:

```sh
bin/console phil:secrets-rotation:advance --init
```

At each deployment, run the same command **without `--init`**: it initializes the secrets you added since, and fails
when the store holds no ring at all.

The rings are kept in `var/secrets-rotation/`, one file per secret readable by its owner only, in a directory the
bundle creates for its owner only. Every instance must read the same rings: on several servers, put the directory on a
shared volume, or give the bundle a store of the application's own ([extension points](extension-points.md)). Keep it
out of the web root, and out of backups that others read.

**The directory must survive a deployment.** `var/` is often recreated with each release: share
`var/secrets-rotation/` between releases (`shared_dirs` of Deployer, a volume of the container), or set `directory` to a
path outside the release. If it is lost, every key is: what they signed is refused, and what they encrypted can no
longer be read. That is why nothing but `--init` fills an empty store, neither the command nor the schedule: an empty
store after the first installation means a directory that is not shared or not mounted.

## The daily advance

With `symfony/scheduler`, the schedule `phil_secrets_rotation` sends `AdvanceSecrets` once a day; run its transport
with the others:

```sh
bin/console messenger:consume scheduler_phil_secrets_rotation
```

The schedule is stateful and runs only the last missed run after a stop. Without the Scheduler, run
`phil:secrets-rotation:advance` once a day from a cron instead. `schedule: false` leaves the schedule out.
