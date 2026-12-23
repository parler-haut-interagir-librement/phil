<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Phil\MonitoringBundle\Application\Check\QueueWaitCheck;
use Phil\MonitoringBundle\Application\Queue\QueueWait;
use Phil\MonitoringBundle\Domain\Exception\InvalidValue;
use Phil\MonitoringBundle\Domain\ValueObject\CheckOutcome;
use Phil\MonitoringBundle\Infrastructure\Messenger\DoctrineQueueWaitReader;
use Phil\MonitoringBundle\Tests\Unit\Support\FixedQueueWait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(QueueWaitCheck::class)]
#[CoversClass(DoctrineQueueWaitReader::class)]
#[CoversClass(QueueWait::class)]
final class QueueWaitTest extends TestCase
{
    private Connection $connection;

    private string $timezone;

    protected function setUp(): void
    {
        $this->timezone = date_default_timezone_get();
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        // The table of symfony/doctrine-messenger, its dates written in UTC.
        $this->connection->executeStatement('CREATE TABLE messenger_messages (id INTEGER PRIMARY KEY AUTOINCREMENT, body TEXT NOT NULL, headers TEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL)');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
    }

    public function testACheckWithoutADueMessageIsUp(): void
    {
        self::assertEquals(CheckOutcome::up('No message due.'), new QueueWaitCheck(new FixedQueueWait(null), 'messenger_wait.async', 0)->check());
        self::assertSame('messenger_wait.async', new QueueWaitCheck(new FixedQueueWait(null), 'messenger_wait.async')->name());
    }

    public function testACheckIsDegradedOnceTheMostOverdueMessageWaitsPastItsThreshold(): void
    {
        $late = new FixedQueueWait(new QueueWait(1080, 601));

        self::assertEquals(CheckOutcome::degraded('Oldest message sent 1080 s ago, most overdue late by 601 s, over 600 s.'), new QueueWaitCheck($late, 'messenger_wait.async', 600)->check());
        self::assertEquals(CheckOutcome::up('Oldest message sent 1080 s ago, most overdue late by 601 s.'), new QueueWaitCheck($late, 'messenger_wait.async', 601)->check());
        self::assertEquals(CheckOutcome::up('Oldest message sent 1080 s ago, most overdue late by 601 s.'), new QueueWaitCheck($late, 'messenger_wait.async')->check());
    }

    public function testACheckIsDegradedOnceTheOldestMessageIsOlderThanItsThreshold(): void
    {
        $old = new FixedQueueWait(new QueueWait(1080, 601));

        self::assertEquals(CheckOutcome::degraded('Oldest message sent 1080 s ago, over 1079 s, most overdue late by 601 s.'), new QueueWaitCheck($old, 'messenger_wait.async', maxAge: 1079)->check());
        self::assertEquals(CheckOutcome::up('Oldest message sent 1080 s ago, most overdue late by 601 s.'), new QueueWaitCheck($old, 'messenger_wait.async', maxAge: 1080)->check());
        self::assertEquals(CheckOutcome::degraded('Oldest message sent 1080 s ago, over 900 s, most overdue late by 601 s, over 600 s.'), new QueueWaitCheck($old, 'messenger_wait.async', 600, 900)->check());
    }

    public function testAnEmptyQueueHasNoWait(): void
    {
        self::assertNull($this->reader('2026-12-08 12:00:00 UTC')->wait());
    }

    public function testTheWaitOfTheDueMessagesOfTheQueue(): void
    {
        // Sent at 11:30 for 11:40, late by 20 minutes.
        $this->message('default', '2026-12-08 11:30:00', '2026-12-08 11:40:00');
        // Sent at 11:45, due at once.
        $this->message('default', '2026-12-08 11:45:00', '2026-12-08 11:45:00');
        // Due exactly now: counted, late by nothing.
        $this->message('default', '2026-12-08 10:00:00', '2026-12-08 12:00:00');
        // Not due yet, held by a worker, or in another queue: not waiting.
        $this->message('default', '2026-12-08 08:00:00', '2026-12-08 12:00:01');
        $this->message('default', '2026-12-08 07:00:00', '2026-12-08 07:00:00', '2026-12-08 11:59:55');
        $this->message('mails', '2026-12-08 06:00:00', '2026-12-08 06:00:00');

        self::assertEquals(new QueueWait(7200, 1200), $this->reader('2026-12-08 12:00:00 UTC')->wait());
        self::assertEquals(new QueueWait(21600, 21600), $this->reader('2026-12-08 12:00:00 UTC', queue: 'mails')->wait());
    }

    public function testOnlyMessagesDelayedToLaterHaveNoWait(): void
    {
        $this->message('default', '2026-12-08 11:00:00', '2026-12-08 18:00:00');

        self::assertNull($this->reader('2026-12-08 12:00:00 UTC')->wait());
        self::assertEquals(new QueueWait(25440, 240), $this->reader('2026-12-08 18:04:00 UTC')->wait());
    }

    public function testAMessageLeftByItsWorkerIsDueAgainAfterTheRedeliverTimeout(): void
    {
        $this->message('default', '2026-12-08 09:00:00', '2026-12-08 09:10:00', '2026-12-08 09:30:00');

        // The transport delivers it again only once more than the timeout has passed.
        self::assertNull(new DoctrineQueueWaitReader($this->connection, new MockClock('2026-12-08 10:30:00 UTC'))->wait());
        self::assertEquals(new QueueWait(5401, 1), new DoctrineQueueWaitReader($this->connection, new MockClock('2026-12-08 10:30:01 UTC'))->wait());
        self::assertEquals(new QueueWait(1860, 1), $this->reader('2026-12-08 09:31:00 UTC', redeliverTimeout: 59)->wait());
    }

    public function testTheMostOverdueIsAmongTheMessagesNeverTakenAndThoseLeftByAWorker(): void
    {
        // Due again since 11:30, although it was first available at 09:00.
        $this->message('default', '2026-12-08 09:00:00', '2026-12-08 09:00:00', '2026-12-08 10:30:00');
        $this->message('default', '2026-12-08 11:50:00', '2026-12-08 11:50:00');

        self::assertEquals(new QueueWait(10800, 1800), $this->reader('2026-12-08 12:00:00 UTC')->wait());

        $this->message('default', '2026-12-08 11:20:00', '2026-12-08 11:20:00');

        self::assertEquals(new QueueWait(10800, 2400), $this->reader('2026-12-08 12:00:00 UTC')->wait());
    }

    public function testAnUnreadableDeliveryDateThrows(): void
    {
        $this->message('default', '2026-12-08 09:00:00', '2026-12-08 09:00:00', '2026-12-08 09:30');

        $this->expectException(InvalidValue::class);

        $this->reader('2026-12-08 12:00:00 UTC')->wait();
    }

    public function testTheDatesAreReadInUtcWhateverTheTimeZones(): void
    {
        date_default_timezone_set('America/Toronto');
        $this->message('default', '2026-12-08 16:50:00', '2026-12-08 16:55:00');

        // 12:00 in Montreal is 17:00 UTC.
        self::assertEquals(new QueueWait(600, 300), $this->reader('2026-12-08 12:00:00 America/Montreal')->wait());
    }

    public function testAMessageDatedAfterTheClockWaitsNothing(): void
    {
        // A clock behind the database's: the message was written after the reader's now.
        $this->message('default', '2026-12-08 12:00:30', '2026-12-08 11:59:00');

        self::assertEquals(new QueueWait(0, 60), $this->reader('2026-12-08 12:00:00 UTC')->wait());
    }

    public function testADateOutOfTheFormatOfThePlatformThrows(): void
    {
        // Without its seconds, the date still sorts before now as a string, but is not the platform's format.
        $this->message('default', '2026-12-08 11:00:00', '2026-12-08 11:00');

        $this->expectExceptionObject(InvalidValue::because('The table "messenger_messages" holds a date that is not in the format "Y-m-d H:i:s" of its platform.'));

        $this->reader('2026-12-08 12:00:00 UTC')->wait();
    }

    public function testAnUnreadableSendingDateThrows(): void
    {
        $this->message('default', '8 Dec 2026', '2026-12-08 11:00:00');

        $this->expectException(InvalidValue::class);

        $this->reader('2026-12-08 12:00:00 UTC')->wait();
    }

    public function testATableAndQueueOfTheirOwn(): void
    {
        $this->connection->executeStatement('CREATE TABLE ops_messages AS SELECT * FROM messenger_messages');
        $this->connection->insert('ops_messages', ['body' => '', 'headers' => '[]', 'queue_name' => 'exports', 'created_at' => '2026-12-08 11:59:00', 'available_at' => '2026-12-08 11:59:30']);

        self::assertEquals(new QueueWait(60, 30), new DoctrineQueueWaitReader($this->connection, new MockClock(new DateTimeImmutable('2026-12-08 12:00:00 UTC')), 'ops_messages', 'exports')->wait());
    }

    private function reader(string $now, string $queue = 'default', int $redeliverTimeout = 3600): DoctrineQueueWaitReader
    {
        $now = new DateTimeImmutable($now);

        return new DoctrineQueueWaitReader($this->connection, new MockClock($now, $now->getTimezone()), queueName: $queue, redeliverTimeout: $redeliverTimeout);
    }

    private function message(string $queue, string $createdAt, string $availableAt, ?string $deliveredAt = null): void
    {
        $this->connection->insert('messenger_messages', ['body' => '', 'headers' => '[]', 'queue_name' => $queue, 'created_at' => $createdAt, 'available_at' => $availableAt, 'delivered_at' => $deliveredAt]);
    }
}
