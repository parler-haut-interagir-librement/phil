<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\SmsBundle\Domain\ConsentRecord;
use Phil\SmsBundle\Domain\ConsentSource;
use Phil\SmsBundle\Domain\ConsentStatus;
use Phil\SmsBundle\Domain\Exception\InvalidSms;
use Phil\SmsBundle\Domain\Exception\UnreadableConsentRecord;
use Phil\SmsBundle\Infrastructure\Doctrine\ConsentSchemaListener;
use Phil\SmsBundle\Infrastructure\Doctrine\ConsentTable;
use Phil\SmsBundle\Infrastructure\Doctrine\DbalConsentStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The store on SQLite in memory: what is kept and read back, in which order, and the rows that no longer read.
 */
#[CoversClass(DbalConsentStore::class)]
#[CoversClass(ConsentTable::class)]
#[CoversClass(ConsentSchemaListener::class)]
#[CoversClass(UnreadableConsentRecord::class)]
final class DbalConsentStoreTest extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    }

    public function testTheRecordsOfEachNumberAreReadBackInTheOrderAdded(): void
    {
        $store = $this->store();
        $out = new ConsentRecord('+33612345678', ConsentStatus::OptedOut, new DateTimeImmutable('2026-12-10 09:00:00 UTC'), ConsentSource::Keyword, 'ARRÊT 🙏');
        $other = new ConsentRecord('+15145550100', ConsentStatus::OptedOut, new DateTimeImmutable('2026-12-10 09:30:00 UTC'), ConsentSource::ProviderReport, 'remote-event:EV1');
        // Recorded earlier than the withdrawal, added after it: the order added is the order kept.
        $in = new ConsentRecord('+33612345678', ConsentStatus::OptedIn, new DateTimeImmutable('2026-12-10 08:00:00 UTC'), ConsentSource::Application, '');
        $store->add($out);
        $store->add($other);
        $store->add($in);

        self::assertEquals([$out, $in], $store->history('+33612345678'));
        self::assertEquals($in, $store->latest('+33612345678'));
        self::assertEquals($other, $store->latest('+15145550100'));
        self::assertNull($store->latest('+33700000000'));
        self::assertSame([], $store->history('+33700000000'));
    }

    public function testTheInstantIsKeptInUtc(): void
    {
        $store = $this->store();
        $store->add(new ConsentRecord('+15145550100', ConsentStatus::OptedOut, new DateTimeImmutable('2026-12-10 04:00:00 America/Toronto'), ConsentSource::Keyword, 'STOP'));

        self::assertSame('2026-12-10 09:00:00', $this->connection->fetchOne('SELECT recorded_at FROM '.ConsentTable::NAME));
        self::assertSame('2026-12-10T09:00:00+00:00', $store->latest('+15145550100')?->at->format(\DATE_ATOM));
    }

    public function testTheMessageIsKeptWithWhenItWasSentAndFoundByItsDigest(): void
    {
        $store = $this->store();
        $digest = hash('sha256', 'SM1');
        $record = new ConsentRecord('+15145550100', ConsentStatus::OptedOut, new DateTimeImmutable('2026-12-10 09:01:00 UTC'), ConsentSource::Keyword, 'STOP', $digest, new DateTimeImmutable('2026-12-10 04:00:00 America/Toronto'));
        $store->add($record);

        self::assertEquals($record, $store->latest('+15145550100'));
        self::assertSame('2026-12-10 09:00:00', $this->connection->fetchOne('SELECT message_at FROM '.ConsentTable::NAME));
        self::assertTrue($store->holds('+15145550100', $digest));
        self::assertFalse($store->holds('+15145550100', hash('sha256', 'SM2')));
        self::assertFalse($store->holds('+15145550101', $digest));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool}>
     */
    public static function unreadableRows(): iterable
    {
        $row = ['phone' => '+15145550100', 'status' => 'opted_out', 'recorded_at' => '2026-12-10 09:00:00', 'source' => 'keyword', 'evidence' => 'STOP'];

        yield 'a number that is not in E.164' => [['phone' => '5145550100'] + $row, true];
        yield 'an unknown status' => [['status' => 'maybe'] + $row, false];
        yield 'a status that is not a string' => [['status' => 1] + $row, false];
        yield 'no status' => [['status' => null] + $row, false];
        yield 'an unknown source' => [['source' => 'rumour'] + $row, false];
        yield 'a source that is not a string' => [['source' => 1] + $row, false];
        yield 'no source' => [['source' => null] + $row, false];
        yield 'an instant that does not read' => [['recorded_at' => 'yesterday-ish'] + $row, false];
        yield 'no instant' => [['recorded_at' => null] + $row, false];
        yield 'no evidence' => [['evidence' => null] + $row, false];
        yield 'a digest that is not one' => [['message_digest' => 'SM1'] + $row, true];
        yield 'a time of sending that does not read' => [['message_at' => 'yesterday-ish'] + $row, false];
        yield 'evidence too long' => [['evidence' => str_repeat('x', ConsentRecord::MAX_EVIDENCE + 1)] + $row, true];
    }

    /**
     * A table without types nor constraints, as a hand-made migration or another tool could leave it: each value comes
     * back as it was written.
     *
     * @param array<string, mixed> $row
     */
    #[DataProvider('unreadableRows')]
    public function testARowThatNoLongerReadsIsNeverSkipped(array $row, bool $invalid): void
    {
        $this->connection->executeStatement('CREATE TABLE '.ConsentTable::NAME.' (id INTEGER PRIMARY KEY AUTOINCREMENT, phone, status, recorded_at, source, evidence, message_digest, message_at)');
        $this->connection->insert(ConsentTable::NAME, $row);

        $phone = $row['phone'];
        self::assertIsString($phone);
        $store = new DbalConsentStore($this->connection);

        foreach ([$store->latest(...), $store->history(...)] as $read) {
            try {
                $read($phone);
                self::fail('The row was read.');
            } catch (UnreadableConsentRecord $unreadableConsentRecord) {
                self::assertSame('A row of phil_sms_consent does not read as a change of consent.', $unreadableConsentRecord->getMessage());
                self::assertSame($invalid, $unreadableConsentRecord->getPrevious() instanceof InvalidSms);
            }
        }
    }

    public function testADigestThatIsNotTextNoLongerReads(): void
    {
        $this->connection->executeStatement('CREATE TABLE '.ConsentTable::NAME.' (id INTEGER PRIMARY KEY AUTOINCREMENT, phone, status, recorded_at, source, evidence, message_digest, message_at)');
        $this->connection->executeStatement('INSERT INTO '.ConsentTable::NAME." VALUES (1, '+15145550100', 'opted_out', '2026-12-10 09:00:00', 'keyword', 'STOP', 1, NULL)");

        $this->expectException(UnreadableConsentRecord::class);

        new DbalConsentStore($this->connection)->latest('+15145550100');
    }

    public function testTheTableIsAddedOnce(): void
    {
        $schema = ConsentTable::configure(Schema::editor()->create());

        self::assertSame([
            'CREATE TABLE phil_sms_consent (id INT AUTO_INCREMENT NOT NULL, phone VARCHAR(19) NOT NULL, status VARCHAR(16) NOT NULL, recorded_at DATETIME NOT NULL, source VARCHAR(16) NOT NULL, evidence VARCHAR(2000) NOT NULL, message_digest VARCHAR(64) DEFAULT NULL, message_at DATETIME DEFAULT NULL, INDEX phil_sms_consent_phone (phone, id), PRIMARY KEY (id))',
        ], $schema->toSql(new MySQLPlatform()));
        self::assertSame($schema, ConsentTable::configure($schema));
    }

    public function testTheListenerAddsTheTableToTheSchemaOfItsConnectionOnly(): void
    {
        $listener = new ConsentSchemaListener($this->connection);
        $other = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        $event = $this->event($this->connection);
        $listener->postGenerateSchema($event);
        self::assertTrue($event->getSchema()->hasTable(ConsentTable::NAME));

        $event = $this->event($other);
        $listener->postGenerateSchema($event);
        self::assertFalse($event->getSchema()->hasTable(ConsentTable::NAME));
    }

    private function store(): DbalConsentStore
    {
        foreach (ConsentTable::configure(Schema::editor()->create())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        return new DbalConsentStore($this->connection);
    }

    private function event(Connection $connection): GenerateSchemaEventArgs
    {
        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);

        return new GenerateSchemaEventArgs($entityManager, Schema::editor()->create());
    }
}
