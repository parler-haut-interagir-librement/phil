<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\SmsBundle\Domain\ConsentRecord;
use Phil\SmsBundle\Domain\ConsentSource;
use Phil\SmsBundle\Domain\ConsentStatus;
use Phil\SmsBundle\Infrastructure\Doctrine\ConsentTable;
use Phil\SmsBundle\Infrastructure\Doctrine\DbalConsentStore;
use PHPUnit\Framework\TestCase;

/**
 * The store on a real server read from the environment: the records of a number in the order added, the last one, and
 * the longest evidence in characters outside the BMP.
 */
abstract class ServerConsentStoreTestCase extends TestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testTheRecordsAreKeptAndReadBack(): void
    {
        $store = new DbalConsentStore($this->connection());
        $out = new ConsentRecord('+15145550100', ConsentStatus::OptedOut, new DateTimeImmutable('2026-12-10 09:00:00 UTC'), ConsentSource::Keyword, str_repeat('🙏', ConsentRecord::MAX_EVIDENCE));
        $other = new ConsentRecord('+15145550101', ConsentStatus::OptedOut, new DateTimeImmutable('2026-12-10 09:00:00 UTC'), ConsentSource::ProviderReport, 'remote-event:EV1');
        $in = new ConsentRecord('+15145550100', ConsentStatus::OptedIn, new DateTimeImmutable('2026-12-10 04:30:00 America/Toronto'), ConsentSource::Application, '');
        $store->add($out);
        $store->add($other);
        $store->add($in);

        self::assertEquals([$out, $in], $store->history('+15145550100'));
        self::assertEquals($in, $store->latest('+15145550100'));
        self::assertEquals($other, $store->latest('+15145550101'));
        self::assertNull($store->latest('+15145550102'));
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    /**
     * The package's table, created afresh: only that one, since the server is shared with the tests of other packages.
     */
    private function connection(): Connection
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $this->connection = $connection;
        $connection->executeStatement('DROP TABLE IF EXISTS '.ConsentTable::NAME);

        foreach (ConsentTable::configure(Schema::editor()->create())->getTables() as $table) {
            $connection->createSchemaManager()->createTable($table);
        }

        return $connection;
    }
}
