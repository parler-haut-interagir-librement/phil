<?php

declare(strict_types=1);

namespace Phil\TermsBundle\Tests\Unit\Infrastructure\Doctrine;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\TermsBundle\Infrastructure\Doctrine\TermsSchemaListener;
use Phil\TermsBundle\Infrastructure\Doctrine\TermsTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The keys of the tables compare byte by byte: `utf8mb4_bin` on MySQL and MariaDB, the default collation, which already
 * does, elsewhere.
 */
#[CoversClass(TermsTables::class)]
#[CoversClass(TermsSchemaListener::class)]
final class TermsTablesCollationTest extends TestCase
{
    public function testTheKeysAreBinaryOnMySqlAndMariaDb(): void
    {
        $expected = [
            TermsTables::VERSIONS => ['policy'],
            TermsTables::ACCEPTANCES => ['member', 'policy'],
            TermsTables::REMINDERS => ['member', 'policy'],
        ];
        ksort($expected);

        foreach ([new MySQLPlatform(), new MariaDBPlatform()] as $platform) {
            self::assertSame($expected, $this->binaryColumns(TermsTables::configure(Schema::editor()->create(), $platform)));
        }
    }

    /**
     * The listener gives `configure()` the platform of its connection, read from its version without a server.
     */
    public function testTheListenerMakesTheKeysBinaryOnMySql(): void
    {
        foreach ([['pdo_mysql', '8.4.0', 'utf8mb4_bin'], ['pdo_mysql', '11.8.0-MariaDB', 'utf8mb4_bin'], ['pdo_pgsql', '17.0', null]] as [$driver, $version, $collation]) {
            $connection = DriverManager::getConnection(['driver' => $driver, 'serverVersion' => $version]);
            $entityManager = self::createStub(EntityManagerInterface::class);
            $entityManager->method('getConnection')->willReturn($connection);
            $event = new GenerateSchemaEventArgs($entityManager, Schema::editor()->create());

            new TermsSchemaListener($connection)->postGenerateSchema($event);

            self::assertSame($collation, $event->getSchema()->getTable(TermsTables::REMINDERS)->getColumn('member')->getCollation(), $version);
        }
    }

    public function testTheKeysKeepTheDefaultCollationElsewhere(): void
    {
        foreach ([new PostgreSQLPlatform(), new SQLitePlatform(), null] as $platform) {
            foreach (TermsTables::configure(Schema::editor()->create(), $platform)->getTables() as $table) {
                foreach ($table->getColumns() as $column) {
                    self::assertNull($column->getCollation(), $column->getObjectName()->toString());
                    self::assertNull($column->getCharset(), $column->getObjectName()->toString());
                }
            }
        }
    }

    /**
     * @return array<string, list<string>>
     */
    private function binaryColumns(Schema $schema): array
    {
        $binary = [];

        foreach ($schema->getTables() as $table) {
            $columns = [];

            foreach ($table->getColumns() as $column) {
                if ('utf8mb4_bin' === $column->getCollation()) {
                    self::assertSame('utf8mb4', $column->getCharset());
                    $columns[] = $column->getObjectName()->toString();
                }
            }

            sort($columns);
            $binary[$table->getObjectName()->toString()] = $columns;
        }

        ksort($binary);

        return $binary;
    }
}
