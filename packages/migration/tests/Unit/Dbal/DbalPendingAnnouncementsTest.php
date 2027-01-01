<?php

declare(strict_types=1);

namespace Phil\Migration\Tests\Unit\Dbal;

use Doctrine\DBAL\Connections\PrimaryReadReplicaConnection;
use Doctrine\DBAL\DriverManager;
use Override;
use Phil\Migration\Dbal\DbalPendingAnnouncements;
use Phil\Migration\Dbal\StoredAnnouncements;
use Phil\Migration\Release;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * On a file of SQLite, and in its memory.
 */
#[CoversClass(DbalPendingAnnouncements::class)]
#[CoversClass(StoredAnnouncements::class)]
final class DbalPendingAnnouncementsTest extends PendingAnnouncementsTestCase
{
    private string $file = '';

    #[Override]
    protected function parameters(): array
    {
        return ['driver' => 'pdo_sqlite', 'path' => $this->file];
    }

    protected function setUp(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'phil-migration-');
        self::assertIsString($file);
        $this->file = $file;
        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        unlink($this->file);
    }

    public function testADatabaseInMemoryIsShared(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        DbalPendingAnnouncements::beside($connection)->replace(['App\\Version1' => new Release([['fr' => '* Un.']])]);

        self::assertTrue($connection->createSchemaManager()->tableExists(DbalPendingAnnouncements::TABLE));
        self::assertSame(['App\\Version1'], array_keys(DbalPendingAnnouncements::beside($connection)->all()));
    }

    public function testWhatWaitsIsReadAndWrittenOnThePrimary(): void
    {
        $connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'wrapperClass' => PrimaryReadReplicaConnection::class,
            'primary' => ['path' => $this->file],
            'replica' => [['path' => $this->file.'.replica']],
        ]);

        DbalPendingAnnouncements::beside($connection)->replace(['App\\Version1' => new Release([['fr' => '* Un.']])]);

        self::assertSame(['App\\Version1'], array_keys(DbalPendingAnnouncements::beside($connection)->all()));
        self::assertSame(['App\\Version1'], array_keys(new DbalPendingAnnouncements($this->connect())->all()));
        self::assertFileDoesNotExist($this->file.'.replica');
    }

    public function testTheAnnouncementsAreStoredInAscii(): void
    {
        $stored = StoredAnnouncements::encode(['App\\Version1' => new Release([['fr' => "* Été 🎲 \xE9."]])]);

        self::assertMatchesRegularExpression('/\\A[\\x20-\\x7E]+\\z/', $stored);
        self::assertSame("* Été 🎲 \u{FFFD}.", StoredAnnouncements::decode($stored)['App\\Version1']->notes[0]['fr']);
    }
}
