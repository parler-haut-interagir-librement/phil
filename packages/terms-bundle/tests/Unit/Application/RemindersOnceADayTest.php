<?php

declare(strict_types=1);

namespace Phil\TermsBundle\Tests\Unit\Application;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Phil\TermsBundle\Application\Handler\SendTermsRemindersHandler;
use Phil\TermsBundle\Infrastructure\Doctrine\DbalReminderLog;
use Phil\TermsBundle\Infrastructure\Doctrine\TermsTables;
use Phil\TermsBundle\Tests\Unit\Fixture\Kit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;

/**
 * The run delivered twice, as two workers or a redelivery by Messenger would: a member is reminded of a version once a
 * day, a reminder that failed is sent by the retry, and the days before are forgotten.
 */
#[CoversClass(SendTermsRemindersHandler::class)]
#[CoversClass(DbalReminderLog::class)]
final class RemindersOnceADayTest extends TestCase
{
    private Connection $connection;

    private Kit $kit;

    private SendTermsRemindersHandler $handler;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (TermsTables::configure(Schema::editor()->create())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        $this->kit = new Kit();
        $this->kit->terms->publish('privacy', ['en' => 'one']);

        $this->handler = new SendTermsRemindersHandler($this->kit->policies, $this->kit->catalog, $this->kit->outstanding(['a', 'b']), $this->kit->notifier, $this->kit->clock, 14, new DbalReminderLog($this->connection));
    }

    public function testASecondRunOfTheDayRemindsNobody(): void
    {
        ($this->handler)();
        $this->kit->later('+13 hours');
        ($this->handler)();

        self::assertSame([['privacy', 1, ['a', 'b']]], $this->kit->notifier->reminders);
    }

    public function testTheNextDayRemindsAgainAndForgetsTheDayBefore(): void
    {
        ($this->handler)();
        $this->kit->later('+14 hours');
        ($this->handler)();

        self::assertSame([['privacy', 1, ['a', 'b']], ['privacy', 1, ['a', 'b']]], $this->kit->notifier->reminders);
        self::assertSame(['2026-05-02', '2026-05-02'], $this->connection->fetchFirstColumn('SELECT reminded_on FROM '.TermsTables::REMINDERS));
    }

    public function testOnlyTheMembersNotRemindedYetAreReminded(): void
    {
        new DbalReminderLog($this->connection)->claim('privacy', 1, ['a'], '2026-05-01');

        ($this->handler)();

        self::assertSame([['privacy', 1, ['b']]], $this->kit->notifier->reminders);
    }

    public function testAReminderThatFailedIsSentByTheRetry(): void
    {
        $failure = new RuntimeException('The notifications are out of reach.');
        $this->kit->notifier->failure = $failure;

        try {
            ($this->handler)();
            self::fail('The failure of the notifier passes.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame($failure, $runtimeException);
        }

        self::assertSame([], $this->connection->fetchFirstColumn('SELECT member FROM '.TermsTables::REMINDERS));

        $withoutLog = new SendTermsRemindersHandler($this->kit->policies, $this->kit->catalog, $this->kit->outstanding(['a', 'b']), $this->kit->notifier, $this->kit->clock);

        try {
            $withoutLog();
            self::fail('The failure of the notifier passes without a log.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame($failure, $runtimeException);
        }

        $this->kit->notifier->failure = null;
        ($this->handler)();

        self::assertSame([['privacy', 1, ['a', 'b']]], $this->kit->notifier->reminders);
    }

    public function testTheDayIsTheDayOfTheSiteTimeZone(): void
    {
        $evening = new MockClock('2026-05-01 22:30:00', 'America/Toronto');
        $handler = new SendTermsRemindersHandler($this->kit->policies, $this->kit->catalog, $this->kit->outstanding(['a', 'b']), $this->kit->notifier, $evening, 14, new DbalReminderLog($this->connection), 'America/Toronto');

        $handler();
        $evening->modify('+1 hour');
        $handler();

        self::assertSame([['privacy', 1, ['a', 'b']]], $this->kit->notifier->reminders);
        self::assertSame(['2026-05-01', '2026-05-01'], $this->connection->fetchFirstColumn('SELECT reminded_on FROM '.TermsTables::REMINDERS));

        $evening->modify('+1 hour');
        $handler();

        self::assertSame([['privacy', 1, ['a', 'b']], ['privacy', 1, ['a', 'b']]], $this->kit->notifier->reminders);
        self::assertSame(['2026-05-02', '2026-05-02'], $this->connection->fetchFirstColumn('SELECT reminded_on FROM '.TermsTables::REMINDERS));
    }

    public function testTheDayIsTheDayInUtcByDefault(): void
    {
        $evening = new MockClock('2026-05-01 22:30:00', 'America/Toronto');
        new SendTermsRemindersHandler($this->kit->policies, $this->kit->catalog, $this->kit->outstanding(['a', 'b']), $this->kit->notifier, $evening, 14, new DbalReminderLog($this->connection))();

        self::assertSame(['2026-05-02', '2026-05-02'], $this->connection->fetchFirstColumn('SELECT reminded_on FROM '.TermsTables::REMINDERS));
    }
}
