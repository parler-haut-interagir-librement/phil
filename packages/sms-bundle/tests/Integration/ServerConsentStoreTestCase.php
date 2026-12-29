<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\TableDiff;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\Phone\PhoneNumber;
use Phil\SmsBundle\Application\Consents;
use Phil\SmsBundle\Domain\ConsentRecord;
use Phil\SmsBundle\Domain\ConsentSource;
use Phil\SmsBundle\Domain\ConsentStatus;
use Phil\SmsBundle\Domain\Contract\ConsentStoreInterface;
use Phil\SmsBundle\Domain\InboundSms;
use Phil\SmsBundle\Infrastructure\Doctrine\ConsentTable;
use Phil\SmsBundle\Infrastructure\Doctrine\DbalConsentStore;
use Phil\SmsBundle\Tests\Unit\Fixture\InterruptedConsentStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The store on a real server read from the environment: the records of a number in the order added, the last one, the
 * longest evidence in characters outside the BMP, and a START and a STOP of two connections at once.
 */
abstract class ServerConsentStoreTestCase extends TestCase
{
    private ?Connection $connection = null;

    private ?Connection $second = null;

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

    /**
     * The table of 0.2 with its rows, brought to this version by what `doctrine:migrations:diff` compares.
     */
    public function testATableOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $connection = $this->connection();
        $connection->executeStatement(\sprintf('ALTER TABLE %s DROP COLUMN message_digest', ConsentTable::NAME));
        $connection->executeStatement(\sprintf('ALTER TABLE %s DROP COLUMN message_at', ConsentTable::NAME));

        foreach (['STOP', 'ARRÊT 🙏'] as $evidence) {
            $connection->insert(ConsentTable::NAME, ['phone' => '+15145550100', 'status' => 'opted_out', 'recorded_at' => '2026-12-10 09:00:00', 'source' => 'keyword', 'evidence' => $evidence]);
        }

        $manager = $connection->createSchemaManager();
        $target = ConsentTable::configure(Schema::editor()->create())->getTable(ConsentTable::NAME);
        $diff = static fn (): TableDiff => $manager->createComparator()->compareTables($manager->introspectTableByUnquotedName(ConsentTable::NAME), $target);
        self::assertCount(2, $diff()->getAddedColumns());
        $manager->alterTable($diff());
        self::assertTrue($diff()->isEmpty());

        $store = new DbalConsentStore($connection);
        $at = new DateTimeImmutable('2026-12-10 09:00:00 UTC');
        self::assertEquals([
            new ConsentRecord('+15145550100', ConsentStatus::OptedOut, $at, ConsentSource::Keyword, 'STOP'),
            new ConsentRecord('+15145550100', ConsentStatus::OptedOut, $at, ConsentSource::Keyword, 'ARRÊT 🙏'),
        ], $store->history('+15145550100'));

        $start = new ConsentRecord('+15145550100', ConsentStatus::OptedIn, $at, ConsentSource::Keyword, 'START', hash('sha256', 'SM1'), $at);
        $store->add($start);
        self::assertEquals($start, $store->latest('+15145550100'));
        self::assertTrue($store->holds('+15145550100', hash('sha256', 'SM1')));
    }

    /**
     * Two processes, each on its connection: the STOP is written between the check of the START and its record.
     */
    public function testAStopWrittenDuringAStartPrevails(): void
    {
        $starting = $this->connection();
        $stopping = $this->secondConnection();
        $stop = fn (): bool => $this->consents(new DbalConsentStore($stopping))->text($this->sms('STOP'), ConsentStatus::OptedOut);

        self::assertFalse($this->consents(new InterruptedConsentStore(new DbalConsentStore($starting), $stop))->text($this->sms('START'), ConsentStatus::OptedIn));
        self::assertTrue($this->consents(new DbalConsentStore($starting))->isOptedOut($this->sms('START')->from));
    }

    /**
     * The STOP takes its identifier first and is committed last: the START, which cannot see it, takes the greater one.
     */
    public function testAStopCommittedAfterAStartPrevails(): void
    {
        $starting = $this->connection();
        $stopping = $this->secondConnection();

        $stopping->beginTransaction();
        $this->consents(new DbalConsentStore($stopping))->text($this->sms('STOP'), ConsentStatus::OptedOut);
        $this->consents(new DbalConsentStore($starting))->text($this->sms('START'), ConsentStatus::OptedIn);
        $stopping->commit();

        self::assertSame('START', new DbalConsentStore($starting)->latest('+15145550100')?->evidence);
        self::assertTrue($this->consents(new DbalConsentStore($starting))->isOptedOut($this->sms('START')->from));
    }

    private function consents(ConsentStoreInterface $store): Consents
    {
        return new Consents($store, new MockClock('2026-12-10 09:05:00'));
    }

    private function sms(string $body): InboundSms
    {
        return new InboundSms(PhoneNumber::parse('+15145550100'), $body, new DateTimeImmutable('2026-12-10 09:00:00 UTC'));
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->second?->close();
        $this->connection = null;
        $this->second = null;
    }

    private function secondConnection(): Connection
    {
        return $this->second = $this->open();
    }

    /**
     * The package's table, created afresh: only that one, since the server is shared with the tests of other packages.
     */
    private function connection(): Connection
    {
        $connection = $this->open();
        $this->connection = $connection;
        $connection->executeStatement('DROP TABLE IF EXISTS '.ConsentTable::NAME);

        foreach (ConsentTable::configure(Schema::editor()->create())->getTables() as $table) {
            $connection->createSchemaManager()->createTable($table);
        }

        return $connection;
    }

    private function open(): Connection
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }
}
