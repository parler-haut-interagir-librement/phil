<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Tests\Unit\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\DigitalDownloads\Claim;
use Phil\DigitalDownloads\Contract\ClaimStore;
use Phil\DigitalDownloads\Doctrine\DbalClaimStore;
use Phil\DigitalDownloads\Doctrine\DownloadTables;
use Phil\DigitalDownloads\Exception\InvalidDownload;
use Phil\DigitalDownloads\Tests\Unit\ClaimStoreContract;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;

#[CoversClass(DbalClaimStore::class)]
#[CoversClass(DownloadTables::class)]
#[CoversClass(Claim::class)]
#[CoversClass(InvalidDownload::class)]
final class DbalClaimStoreTest extends ClaimStoreContract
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

    public function testDatesAreWrittenInUtcToTheMicrosecond(): void
    {
        $this->claims()->save(new Claim('zoe@example.org', 'sample', 'h1', new DateTimeImmutable('2026-12-05 05:00:00.25', new DateTimeZone('America/Toronto'))));

        self::assertSame('2026-12-05T10:00:00.250000Z', $this->connection->fetchOne('SELECT requested_at FROM phil_download_claims'));
    }

    public function testARequestTakenMeanwhileIsNotTakenTwice(): void
    {
        $store = $this->claims();
        $store->save(self::claim('zoe@example.org', 'sample', 'h1'));
        // The delete removes no row, as when another confirmation took the request between the read and the delete.
        $this->connection->executeStatement('CREATE TRIGGER taken BEFORE DELETE ON phil_download_claims BEGIN SELECT RAISE(IGNORE); END');

        self::assertNull($store->take('h1'));
    }

    public function testAMalformedRowIsRefused(): void
    {
        $this->claims()->save(self::claim('zoe@example.org', 'sample', 'h1'));
        $this->connection->executeStatement("UPDATE phil_download_claims SET requested_at = 'yesterday'");

        $this->expectException(InvalidDownload::class);
        $this->expectExceptionMessageIs('"yesterday" is not a date of a request.');

        $this->claims()->find('h1');
    }

    public function testARowWithoutTextIsRefused(): void
    {
        $this->expectException(InvalidDownload::class);
        $this->expectExceptionMessageIs('The column email of a request is not text.');

        new ReflectionMethod(DbalClaimStore::class, 'text')->invoke($this->claims(), ['email' => 5], 'email');
    }

    #[Override]
    protected function claims(): ClaimStore
    {
        return new DbalClaimStore($this->connection);
    }
}
