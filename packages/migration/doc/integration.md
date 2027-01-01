# Integration

The decorators plug into the `DependencyFactory` of Doctrine Migrations. Inside a definition, asking the factory
for the service being defined gives the one Doctrine Migrations makes, which the decorator wraps:

```php
$announcements = new Announcements();
$announcer = new Announcer([new Channel('discord_releases', 'en')], new ChatterPublisher($chatter), $logger);

$dependencyFactory->setDefinition(
    MigrationFactory::class,
    static fn (DependencyFactory $factory): MigrationFactory => new AnnouncingMigrationFactory($factory->getMigrationFactory(), $announcements),
);
$dependencyFactory->setDefinition(
    Migrator::class,
    static fn (DependencyFactory $factory): Migrator => new AnnouncingMigrator(
        $factory->getMigrator(),
        $announcements,
        $announcer,
        DbalPendingAnnouncements::beside($factory->getConnection()),
        $logger,
        $factory->getVersionComparator(),
    ),
);
```

An application that already gives its own `MigrationFactory` wraps that one instead of asking the dependency
factory for it.

`DbalPendingAnnouncements::beside()` keeps the announcements of a failed run in the database that is migrated, on a
connection of its own — see [What waits after a failed run](reference.md#what-waits-after-a-failed-run). The version
comparator is needed only when the application gave its own to Doctrine Migrations.

Both decorators share the same `Announcements`. The library listens to no event of Doctrine Migrations: without
the ORM, Doctrine Migrations dispatches them to an event manager no one can reach, while the migrator sees every run
whatever the application.

A `Publisher` of the application's own replaces `ChatterPublisher` to send anywhere else.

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
