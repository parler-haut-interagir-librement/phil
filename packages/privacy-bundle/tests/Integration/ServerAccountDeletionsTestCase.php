<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\PrivacyBundle\Application\AccountDeletion\AccountDeletions;
use Phil\PrivacyBundle\Application\AccountDeletion\DeletionWorkflow;
use Phil\PrivacyBundle\Application\SubjectErasure;
use Phil\PrivacyBundle\Application\SubjectExport;
use Phil\PrivacyBundle\Domain\AccountDeletion\DeletionPlace;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Infrastructure\Database\DbalAccountDeletions;
use Phil\PrivacyBundle\Infrastructure\Database\PrivacyTables;
use Phil\PrivacyBundle\Infrastructure\Filesystem\EncryptedExportArchive;
use Phil\PrivacyBundle\Tests\Unit\Application\Fixture\FixedExporter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

/**
 * An account deletion run to its end on a real server, with the archive of the bundle: SQLite enforces no length of
 * column.
 */
abstract class ServerAccountDeletionsTestCase extends TestCase
{
    private ?Connection $connection = null;

    private string $directory;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-privacy-deletions-'.bin2hex(random_bytes(4));
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);

        if ($this->connection instanceof Connection) {
            $this->connection->executeStatement('DROP TABLE IF EXISTS '.PrivacyTables::DELETIONS);
            $this->connection->close();
        }
    }

    public function testADeletionIsExportedThenErased(): void
    {
        $clock = new MockClock('2026-01-01T00:00:00Z');
        $archive = new EncryptedExportArchive($this->directory, 'secret', $clock);
        $deletions = new AccountDeletions(
            new DbalAccountDeletions($this->connect()),
            DeletionWorkflow::create(),
            new LockFactory(new InMemoryStore()),
            new SubjectExport([new FixedExporter('members', ['name' => 'Éloïse'])]),
            new SubjectErasure([]),
            $archive,
            $clock,
            'P30D',
            'P7D',
        );
        $id = $deletions->request(DataSubject::fromString('member-1'))->id;
        $clock->modify('+30 days');

        self::assertSame(DeletionPlace::Erased, $deletions->advance($id));
        self::assertStringContainsString('Éloïse', (string) $archive->get($id));
    }

    private function connect(): Connection
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $this->connection = $connection;
        $connection->executeStatement('DROP TABLE IF EXISTS '.PrivacyTables::DELETIONS);
        $platform = $connection->getDatabasePlatform();

        foreach ($platform->getCreateTableSQL(PrivacyTables::configure(Schema::editor()->create(), $platform)->getTable(PrivacyTables::DELETIONS)) as $statement) {
            $connection->executeStatement($statement);
        }

        return $connection;
    }
}
