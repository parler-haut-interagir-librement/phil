# Installation

Register the bundle with `phil/stockroom-bundle`, whose items it rents, `phil/money-bundle`, whose field reads the
amounts, and `phil/ux-kit-bundle`, which draws the pages. With Symfony Flex, the recipe writes the configuration and
mounts the routes under `/rental`.

## The tables

The nine tables are on the connection of `phil_stockroom`. The bundle ships no migration:

- with the Doctrine ORM, `doctrine:migrations:diff` finds them;
- without it, `phil:equipment-rental:schema` shows the SQL, and `--force` runs it.

With `phil_stockroom.store: memory`, the rentals are in memory too, for tests: there is then no page, no erasure and no
privacy module.

## The pages

```yaml
# config/routes/phil_equipment_rental.yaml
phil_equipment_rental:
    resource: '@PhilEquipmentRentalBundle/config/routes.php'
    prefix: /rental
```

The pages need Twig, the forms, the translator, the session and the CSRF protection of the FrameworkBundle, and the
SecurityBundle: without an authorization checker, the pages of the staff are refused to all. Without
`PhilUxKitBundle`, there is no page. They draw these recipes of
`phil/ux-kit-bundle`:

```shell
php bin/console ux:install alert --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install badge --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install button --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install error-summary --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install table --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
```

They are found under the components subdirectory of the `ux_toolkit` configuration; where the Toolkit is not enabled, as
in production often, repeat it in `phil_ux_kit.components.subdirectory`. The kit logs the recipes that are missing.

Give your staff the roles of the [configuration](configuration.md).

## The scheduled commands

| Command | How often | What it does |
|---|---|---|
| `phil:equipment-rental:expire-holds` | Every five minutes | Marks the holds past their time as expired. Their pieces are free already. |
| `phil:equipment-rental:forget` | Every day | Finishes the erasures that waited, and removes the rentals kept long enough. |

With Symfony Scheduler:

```php
#[AsSchedule]
final class RentalSchedule implements ScheduleProviderInterface
{
    public function getSchedule(): Schedule
    {
        return new Schedule()->with(
            RecurringMessage::every('5 minutes', new RunCommandMessage('phil:equipment-rental:expire-holds')),
            RecurringMessage::cron('15 3 * * *', new RunCommandMessage('phil:equipment-rental:forget')),
        );
    }
}
```
