<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Tests\Unit\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use JsonException;
use Override;
use Phil\DigitalDownloads\Contract\EntitlementStore;
use Phil\DigitalDownloads\Doctrine\DbalEntitlementStore;
use Phil\DigitalDownloads\Doctrine\DownloadTables;
use Phil\DigitalDownloads\Entitlement;
use Phil\DigitalDownloads\Exception\InvalidDownload;
use Phil\DigitalDownloads\Tests\Unit\EntitlementStoreContract;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;

#[CoversClass(DbalEntitlementStore::class)]
#[CoversClass(DownloadTables::class)]
#[CoversClass(Entitlement::class)]
#[CoversClass(InvalidDownload::class)]
final class DbalEntitlementStoreTest extends EntitlementStoreContract
{
    private Connection $connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (DownloadTables::configure(Schema::editor()->create(), $this->connection->getDatabasePlatform())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    public function testARightWithTheSameIdentifierIsRefused(): void
    {
        $store = $this->store();
        $store->add(self::right('a', 'zoe@example.org', 'o1', 'guide'));

        $this->expectException(InvalidDownload::class);
        $this->expectExceptionMessageIs('A right has the identifier a already.');

        $store->add(self::right('a', 'zoe@example.org', 'o2', 'guide'));
    }

    public function testARightWithoutABuyerKeepsNone(): void
    {
        $store = $this->store();
        $store->add(self::right('a', 'zoe@example.org', 'o1', 'guide', buyer: null));

        self::assertNull($store->find('a')?->buyer);
        self::assertNull($store->find('a')?->revokedAt);
    }

    public function testDatesAreWrittenInUtcToTheMicrosecond(): void
    {
        $this->store()->add(new Entitlement('a', 'zoe@example.org', 'o1', 'guide', [], null, new DateTimeImmutable('2026-12-05 05:00:00.25', new DateTimeZone('America/Toronto'))));

        self::assertSame('2026-12-05T10:00:00.250000Z', $this->connection->fetchOne('SELECT granted_at FROM phil_download_entitlements'));
    }

    public function testAMalformedRowIsRefused(): void
    {
        $this->store()->add(self::right('a', 'zoe@example.org', 'o1', 'guide'));
        $this->connection->executeStatement("UPDATE phil_download_entitlements SET granted_at = 'yesterday'");

        $this->expectException(InvalidDownload::class);
        $this->expectExceptionMessageIs('"yesterday" is not a date of a right.');

        $this->store()->find('a');
    }

    public function testARowWithoutTextIsRefused(): void
    {
        $store = $this->store();

        $this->expectException(InvalidDownload::class);
        $this->expectExceptionMessageIs('The column email of a right is not text.');

        new ReflectionMethod(DbalEntitlementStore::class, 'entitlement')->invoke($store, ['id' => 'a', 'files' => '[]', 'email' => 5]);
    }

    public function testARowWithNestedFilesIsRefused(): void
    {
        $store = $this->store();

        $this->expectException(JsonException::class);

        new ReflectionMethod(DbalEntitlementStore::class, 'entitlement')->invoke($store, ['id' => 'a', 'files' => '[["book"]]']);
    }

    public function testTheColumnsHaveTheirLengths(): void
    {
        $schema = DownloadTables::configure(Schema::editor()->create(), new SQLitePlatform());
        $columns = static fn (string $table): array => array_merge(...array_map(
            static fn (Column $column): array => [$column->getObjectName()->toString() => [$column->getLength(), $column->getNotnull()]],
            $schema->getTable($table)->getColumns(),
        ));

        self::assertSame([
            'id' => [32, true],
            'email' => [254, true],
            'order_ref' => [128, true],
            'product' => [128, true],
            'files' => [null, true],
            'buyer' => [800, false],
            'granted_at' => [27, true],
            'revoked_at' => [27, false],
        ], $columns(DownloadTables::ENTITLEMENTS));
        self::assertSame(['email' => [254, true], 'secret_hash' => [64, true], 'issued_at' => [27, true]], $columns(DownloadTables::PAGES));
        self::assertSame(['email' => [254, true], 'product' => [128, true], 'secret_hash' => [64, true], 'requested_at' => [27, true]], $columns(DownloadTables::CLAIMS));
    }

    public function testTheTablesAreAddedOnceAndBinaryOnMysql(): void
    {
        $schema = DownloadTables::configure(Schema::editor()->create(), new SQLitePlatform());

        self::assertSame($schema->getTables(), DownloadTables::configure($schema)->getTables());

        $mysql = DownloadTables::configure(Schema::editor()->create(), new MySQLPlatform());
        $email = $mysql->getTable(DownloadTables::ENTITLEMENTS)->getColumn('email');

        self::assertSame('utf8mb4_bin', $email->getCollation());
        self::assertNull($schema->getTable(DownloadTables::PAGES)->getColumn('email')->getCollation());
        self::assertSame('utf8mb4_bin', $mysql->getTable(DownloadTables::CLAIMS)->getColumn('secret_hash')->getCollation());
    }

    #[Override]
    protected function store(): EntitlementStore
    {
        return new DbalEntitlementStore($this->connection);
    }
}
