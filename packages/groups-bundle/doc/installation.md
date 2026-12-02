# Installation

```sh
composer require phil/groups-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\GroupsBundle\PhilGroupsBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with `ext-mbstring`, Symfony 8.2 or later, and Doctrine ORM 3.8 or later for the
Doctrine store.

## The services the bundle reads

The bundle uses two services of the application, both plain libraries:

| Service | Built from | Option to name another |
|---|---|---|
| `Phil\Spaces\Spaces` | `phil/spaces`: a `ModuleRegistry` with `GroupModules::meetings()` among its modules, and a store | `spaces` |
| `Phil\TrustLevels\TrustLevels` | `phil/trust-levels`: a ladder, a store and a clock | `creation.trust_levels` |

```yaml
# config/services.yaml
services:
    Phil\Spaces\ModuleRegistry:
        arguments:
            - ['@app.module.meetings', '@app.module.forum']
    app.module.meetings:
        class: Phil\Spaces\ModuleDefinition
        factory: ['Phil\GroupsBundle\Application\GroupModules', 'meetings']
    Phil\Spaces\Spaces:
        arguments: ['@Phil\Spaces\ModuleRegistry', '@app.space_store', '@?event_dispatcher']
```

`TrustLevels` is needed only while `creation.privilege` is set, which it is by default. An application without trust
levels sets `creation.privilege: ~` or names its own policy in `creation.policy`.

## The tables

With Doctrine, the bundle adds its attribute mapping to the ORM and keeps four tables: `phil_groups_group`,
`phil_groups_membership`, `phil_groups_meeting` and `phil_groups_attendance`. Generate the migration with Doctrine
Migrations as for the application's own entities.
