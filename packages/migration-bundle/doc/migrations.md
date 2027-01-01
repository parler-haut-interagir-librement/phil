# Migrations

## A migration that announces

```php
use Phil\Migration\AnnouncingMigration;
use Phil\Migration\News;

final class Version20261104120000 extends AnnouncingMigration
{
    public function up(Schema $schema): void
    {
        $this->note(['fr' => '* Nouveau calendrier.', 'en' => '* A new calendar.']);
        $this->news(['fr' => new News('Le calendrier', ['Tous les événements, au même endroit.'], 'https://example.com/calendrier')]);

        $this->addSql('...');
    }
}
```

The notes and news of every migration of a run are sent together once the run succeeds: nothing on `--dry-run`, and
nothing when a run fails. A skipped migration announces nothing. A note that two migrations of the run bring, such as
the one a helper of the application adds whenever the libraries are updated, is told once on each channel, where it
first comes.

A migration that announces from a helper of its own, with a translator or the router, does so as the factory of the
application gives them; the bundle only adds the announcements.

## When a deployment fails

The announcements of the migrations a failed run leaves in place wait in the database, in the table
`phil_migration_pending`, and go with the next `doctrine:migrations:migrate` that succeeds: one announcement for both,
in the order of the versions. The table exists only while something waits. A migration reverted since is no longer
announced, and a run down sends nothing of what waits.

When there is no migration left to run, Doctrine Migrations stops before the bundle, with `--allow-no-migration` or not:
what waits stays for the next run that executes a migration. The whole behaviour is in the
[reference of `phil/migration`](https://github.com/parler-haut-interagir-librement/migration/blob/main/doc/reference.md#what-waits-after-a-failed-run).

## Changing a table on MySQL

On MySQL and MariaDB, a migration that creates, changes or drops a table says that it is not transactional:

```php
final class Version20261104130000 extends AnnouncingMigration
{
    public function up(Schema $schema): void
    {
        $this->note(['fr' => '* Les événements ont un lieu.', 'en' => '* Events have a place.']);
        $this->addSql('ALTER TABLE event ADD place VARCHAR(100) DEFAULT NULL');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
```

They commit the open transaction at the first `CREATE`, `ALTER` or `DROP TABLE`, while DBAL still counts it as open.
The next migration that goes through the EntityManager then sets a `SAVEPOINT` in a transaction that no longer exists,
and fails: `SAVEPOINT DOCTRINE_2 does not exist`.

Keep such a migration to its tables, and move the data in another one: without a transaction, what ran before an error
stays. Doctrine Migrations refuses `--all-or-nothing` for a run that holds one.

## A base class of one's own

```php
use Doctrine\Migrations\AbstractMigration;
use Phil\Migration\Announces;
use Phil\Migration\Announcing;

abstract class SiteMigration extends AbstractMigration implements Announcing
{
    use Announces;
}
```

## A factory of one's own

A factory the application gives DoctrineMigrationsBundle stays the one that makes the migrations; the bundle
decorates it:

```yaml
doctrine_migrations:
    services:
        'Doctrine\Migrations\Version\MigrationFactory': 'App\Doctrine\Migrations\MigrationFactory'
```

The same goes for a `Doctrine\Migrations\Migrator` given there.

The bundle's decoration comes after the others of the same service: DoctrineMigrationsBundle decorates its own
factory to return the migrations of the container, and the announcements are given to what that factory returns.

## Migrations of the container

With `enable_service_migrations`, DoctrineMigrationsBundle takes migrations from the container, tagged
`doctrine_migrations.migration`, and those no directory lists never go through a factory. Each one that is
`Announcing` gets the announcements as the container builds it, through a call to `announceWith()`:

```yaml
doctrine_migrations:
    enable_service_migrations: true

services:
    App\Migrations\Version20261104000200:
        autoconfigure: true
```

A migration whose definition already calls `announceWith()` keeps that call.

## One process, one run

Doctrine Migrations freezes a migration once it ran, dry run included. Each `doctrine:migrations:migrate` runs in
its own process, as the console does; a test that runs the migrations twice boots its kernel again in between.
