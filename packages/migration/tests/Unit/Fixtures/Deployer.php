<?php

declare(strict_types=1);

namespace Phil\Migration\Tests\Unit\Fixtures;

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\Configuration\Configuration;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ExistingConfiguration;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\Storage\TableMetadataStorageConfiguration;
use Doctrine\Migrations\Migrator;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Direction;
use Doctrine\Migrations\Version\MigrationFactory;
use Doctrine\Migrations\Version\Version;
use Phil\Migration\Announcements;
use Phil\Migration\Announcer;
use Phil\Migration\AnnouncingMigrationFactory;
use Phil\Migration\AnnouncingMigrator;
use Phil\Migration\Channel;
use Phil\Migration\Content;
use Phil\Migration\Contract\PendingAnnouncements;

/**
 * Runs the migrations of `Deployment/` as the commands of Doctrine do, each deployment on the connection it is given.
 */
final readonly class Deployer
{
    public const string VERSIONS = 'phil_migration_test_versions';

    public function __construct(
        private RecordingPublisher $publisher,
        private PendingAnnouncements $pending,
        private RecordingLogger $logger = new RecordingLogger(),
    ) {
    }

    /**
     * `doctrine:migrations:migrate`, up to the latest version.
     */
    public function migrate(Connection $connection, bool $dryRun = false): void
    {
        $factory = $this->factory($connection);
        $latest = $factory->getVersionAliasResolver()->resolveVersionAlias('latest');
        $factory->getMigrator()->migrate($factory->getMigrationPlanCalculator()->getPlanUntilVersion($latest), new MigratorConfiguration()->setDryRun($dryRun));
    }

    /**
     * `doctrine:migrations:execute` `--down` of the versions given.
     *
     * @param list<class-string> $versions
     */
    public function revert(Connection $connection, array $versions, bool $dryRun = false, bool $allOrNothing = false): void
    {
        $factory = $this->factory($connection);
        $plan = $factory->getMigrationPlanCalculator()->getPlanForVersions(array_map(static fn (string $version): Version => new Version($version), $versions), Direction::DOWN);
        $factory->getMigrator()->migrate($plan, new MigratorConfiguration()->setDryRun($dryRun)->setAllOrNothing($allOrNothing));
    }

    private function factory(Connection $connection): DependencyFactory
    {
        $announcements = new Announcements();
        $announcer = new Announcer([new Channel('alice', 'fr'), new Channel('news', 'fr', Content::News)], $this->publisher);

        $storage = new TableMetadataStorageConfiguration();
        $storage->setTableName(self::VERSIONS);

        $configuration = new Configuration();
        $configuration->addMigrationsDirectory(__NAMESPACE__.'\\Deployment', __DIR__.'/Deployment');
        $configuration->setMetadataStorageConfiguration($storage);

        $factory = DependencyFactory::fromConnection(new ExistingConfiguration($configuration), new ExistingConnection($connection));
        $factory->setDefinition(MigrationFactory::class, static fn (DependencyFactory $factory): MigrationFactory => new AnnouncingMigrationFactory($factory->getMigrationFactory(), $announcements));
        $factory->setDefinition(Migrator::class, fn (DependencyFactory $factory): Migrator => new AnnouncingMigrator($factory->getMigrator(), $announcements, $announcer, $this->pending, $this->logger));
        $factory->getMetadataStorage()->ensureInitialized();

        return $factory;
    }
}
