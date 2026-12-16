<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Tests\Integration;

use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\TimezoneDisplayBundle\Infrastructure\Doctrine\DbalAccountTimeZoneStore;
use Phil\TimezoneDisplayBundle\Infrastructure\Doctrine\TimezoneDisplayTables;
use PHPUnit\Framework\TestCase;

/**
 * The store on a real server read from the environment: the booleans each driver gives read alike, the first row of an
 * account written inside the application's transaction, which lives on, and identifiers that differ by case or accent
 * kept apart.
 */
abstract class ServerStoresTestCase extends TestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testAZoneAndARefusalComeBack(): void
    {
        $store = $this->store();
        $store->decline('ada');
        $store->save('bob', new DateTimeZone('Asia/Calcutta'));

        self::assertTrue($store->hasDeclined('ada'));
        self::assertNull($store->zoneOf('ada'));
        self::assertFalse($store->hasDeclined('bob'));
        self::assertSame('Asia/Calcutta', $store->zoneOf('bob')?->getName());
        self::assertFalse($store->hasDeclined('carol'));

        $store->forget('ada');

        self::assertFalse($store->hasDeclined('ada'));
    }

    public function testTheFirstRowIsWrittenInsideTheApplicationsTransactionWhichLivesOn(): void
    {
        $store = $this->store();

        $this->connection()->transactional(static function () use ($store): void {
            $store->decline('ada');
            $store->save('ada', new DateTimeZone('Europe/Paris'));
            $store->decline('ada');
        });

        self::assertTrue($store->hasDeclined('ada'));
        self::assertSame('Europe/Paris', $store->zoneOf('ada')?->getName());
    }

    public function testIdentifiersThatDifferByCaseOrAccentAreKeptApart(): void
    {
        $store = $this->store();
        $store->save('ada-é', new DateTimeZone('Europe/Paris'));
        $store->save('ada-e', new DateTimeZone('Asia/Tokyo'));
        $store->save('Ada-E', new DateTimeZone('America/Toronto'));

        self::assertSame('Europe/Paris', $store->zoneOf('ada-é')?->getName());
        self::assertSame('Asia/Tokyo', $store->zoneOf('ada-e')?->getName());
        self::assertSame('America/Toronto', $store->zoneOf('Ada-E')?->getName());
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    protected function connection(): Connection
    {
        if ($this->connection instanceof Connection) {
            return $this->connection;
        }

        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server (phil-dev services up).', $this->variable()));
        }

        $connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $this->connection = $connection;
        $connection->executeStatement('DROP TABLE IF EXISTS '.TimezoneDisplayTables::ACCOUNTS);
        $manager = $connection->createSchemaManager();

        foreach (TimezoneDisplayTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->getTables() as $table) {
            $manager->createTable($table);
        }

        return $connection;
    }

    private function store(): DbalAccountTimeZoneStore
    {
        return new DbalAccountTimeZoneStore($this->connection());
    }
}
