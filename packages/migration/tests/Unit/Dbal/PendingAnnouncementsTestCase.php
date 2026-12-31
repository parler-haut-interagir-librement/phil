<?php

declare(strict_types=1);

namespace Phil\Migration\Tests\Unit\Dbal;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception;
use Override;
use Phil\Migration\Dbal\DbalPendingAnnouncements;
use Phil\Migration\News;
use Phil\Migration\Release;
use Phil\Migration\Tests\Unit\Fixtures\Deployer;
use Phil\Migration\Tests\Unit\Fixtures\Deployment\Version2Noted;
use Phil\Migration\Tests\Unit\Fixtures\Deployment\Version3Transactional;
use Phil\Migration\Tests\Unit\Fixtures\RecordingLogger;
use Phil\Migration\Tests\Unit\Fixtures\RecordingPublisher;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * The announcements that wait in a real database, from one deployment to the next, each on a new connection.
 *
 * @phpstan-import-type Params from DriverManager
 */
abstract class PendingAnnouncementsTestCase extends TestCase
{
    private const array TABLES = [DbalPendingAnnouncements::TABLE, Deployer::VERSIONS, 'phil_migration_test'];

    /**
     * @return Params
     */
    abstract protected function parameters(): array;

    #[Override]
    protected function setUp(): void
    {
        $this->dropTables();
    }

    #[Override]
    protected function tearDown(): void
    {
        Version3Transactional::$breaks = false;
        $this->dropTables();
    }

    public function testAFailedDeploymentIsAnnouncedOnceWithTheOneThatSucceeds(): void
    {
        $publisher = new RecordingPublisher();
        $logger = new RecordingLogger();
        $failure = $this->failingDeployment($publisher, $logger);

        self::assertStringContainsString($this->failure(), $failure->getMessage());
        self::assertSame([], $publisher->published);
        self::assertSame([], $logger->logged);
        self::assertTrue($this->connect()->createSchemaManager()->tableExists(DbalPendingAnnouncements::TABLE));

        Version3Transactional::$breaks = false;
        $connection = $this->connect();
        new Deployer($publisher, DbalPendingAnnouncements::beside($connection), $logger)->migrate($connection);

        self::assertSame([
            ['alice', "* Nouvelle carte 🎲.\n* Première écriture.\n* Troisième."],
            ['news', "Le calendrier\nÉté comme hiver.\nhttps://example.com/calendrier"],
        ], $publisher->published);
        self::assertSame([], $logger->logged);
        self::assertFalse($this->connect()->createSchemaManager()->tableExists(DbalPendingAnnouncements::TABLE));
    }

    public function testWhatWaitsIsReplacedEntirely(): void
    {
        $pending = DbalPendingAnnouncements::beside($this->connect());
        self::assertSame([], $pending->all());
        $pending->replace([]);
        self::assertFalse($this->connect()->createSchemaManager()->tableExists(DbalPendingAnnouncements::TABLE));

        $both = ['App\\Version2' => new Release([['fr' => '* Deux.'], ['fr' => '* Deux encore.']]), 'App\\Version1' => new Release([], [['fr' => new News('Un')]])];
        $pending->replace($both);
        self::assertEquals($both, $pending->all());
        self::assertSame(['App\\Version2', 'App\\Version1'], array_keys($pending->all()));

        $one = ['App\\Version3' => new Release([['fr' => '* Trois.']])];
        $pending->replace($one);
        self::assertEquals($one, $pending->all());

        $pending->replace([]);
        self::assertSame([], $pending->all());
        self::assertFalse($this->connect()->createSchemaManager()->tableExists(DbalPendingAnnouncements::TABLE));
    }

    public function testAnEmptiedTableHoldsNothing(): void
    {
        $connection = $this->connect();
        $pending = new DbalPendingAnnouncements($connection);
        $pending->replace(['App\\Version1' => new Release([['fr' => '* Un.']])]);
        self::assertTrue($connection->isConnected());

        $connection->executeStatement('DELETE FROM '.DbalPendingAnnouncements::TABLE);
        self::assertSame([], $pending->all());
    }

    public function testASchemaFilterDoesNotHideWhatWaits(): void
    {
        $configuration = new Configuration();
        $configuration->setSchemaAssetsFilter(static fn (): bool => false);

        $pending = DbalPendingAnnouncements::beside(DriverManager::getConnection($this->parameters(), $configuration));
        $pending->replace(['App\\Version1' => new Release([['fr' => '* Un.']])]);

        self::assertSame(['App\\Version1'], array_keys($pending->all()));
    }

    /**
     * What the third migration fails with.
     */
    protected function failure(): string
    {
        Version3Transactional::$breaks = true;

        return 'Broken.';
    }

    protected function connect(): Connection
    {
        return DriverManager::getConnection($this->parameters());
    }

    private function failingDeployment(RecordingPublisher $publisher, RecordingLogger $logger): Throwable
    {
        $this->failure();
        $connection = $this->connect();

        try {
            new Deployer($publisher, DbalPendingAnnouncements::beside($connection), $logger)->migrate($connection);
        } catch (Exception|RuntimeException $failure) {
            return $failure;
        }

        self::fail('The deployment did not fail.');
    }

    private function dropTables(): void
    {
        Version2Noted::$note = '* Première écriture.';
        $connection = $this->connect();

        foreach (self::TABLES as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table);
        }

        $connection->close();
    }
}
