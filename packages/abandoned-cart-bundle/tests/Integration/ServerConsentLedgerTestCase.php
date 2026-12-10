<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\AbandonedCartBundle\Domain\Contract\ConsentLedger;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\AbandonedCartTables;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\DbalConsentLedger;
use Phil\AbandonedCartBundle\Tests\Unit\Infrastructure\ConsentLedgerContract;

/**
 * The ledger of consents on a real server read from the environment: the contract of every ledger, the subquery that
 * finds the addresses withdrawn before a date included.
 */
abstract class ServerConsentLedgerTestCase extends ConsentLedgerContract
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function setUp(): void
    {
        $connection = $this->connection();
        $schema = AbandonedCartTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform());
        $manager = $connection->createSchemaManager();

        foreach ($schema->getTables() as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table->getObjectName()->toString());
            $manager->createTable($table);
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    #[Override]
    protected function ledger(): ConsentLedger
    {
        return new DbalConsentLedger($this->connection());
    }

    private function connection(): Connection
    {
        if ($this->connection instanceof Connection) {
            return $this->connection;
        }

        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server (phil-dev services up).', $this->variable()));
        }

        $this->connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));

        return $this->connection;
    }
}
