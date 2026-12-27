<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\FederationTables;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\Rows;
use Phil\ActivitypubBundle\Tests\Fixtures\Stores;
use Phil\ActivitypubBundle\Tests\Fixtures\StoresTestCase;

/**
 * The same stores on a real server.
 */
abstract class ServerStoresTestCase extends StoresTestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testTheTablesMadeAreTheTablesAsked(): void
    {
        $this->stores();
        $manager = $this->connection()->createSchemaManager();

        foreach (FederationTables::configure(Schema::editor()->create(), $this->connection()->getDatabasePlatform())->getTables() as $table) {
            $made = $manager->introspectTableByUnquotedName($table->getObjectName()->getUnqualifiedName()->getValue());
            self::assertTrue($manager->createComparator()->compareTables($made, $table)->isEmpty(), $table->getObjectName()->toString());
        }
    }

    public function testARowInsertedTwiceLeavesTheOpenTransactionUsable(): void
    {
        $this->stores();
        $rows = new Rows($this->connection());
        $row = ['host_hash' => 'h', 'host' => 'a', 'version' => '1'];

        $this->connection()->transactional(static function () use ($rows, $row): void {
            self::assertTrue($rows->insert(FederationTables::SIGNATURE_VERSIONS, $row));
            self::assertFalse($rows->insert(FederationTables::SIGNATURE_VERSIONS, $row));
            $rows->save(FederationTables::SIGNATURE_VERSIONS, ['host_hash' => 'h'], ['version' => '2']);
        });

        self::assertSame('2', $this->connection()->fetchOne('SELECT version FROM '.FederationTables::SIGNATURE_VERSIONS));
    }

    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    protected function stores(): Stores
    {
        return Stores::in($this->connection());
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

        return $this->connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'mariadb' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }
}
