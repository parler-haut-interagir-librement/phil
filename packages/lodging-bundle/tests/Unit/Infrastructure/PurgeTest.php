<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Phil\LodgingBundle\Application\Lodging;
use Phil\LodgingBundle\Application\Message\PurgeEndedEvents;
use Phil\LodgingBundle\Infrastructure\Console\PurgeCommand;
use Phil\LodgingBundle\Infrastructure\Memory\InMemoryLodgingStore;
use Phil\LodgingBundle\Infrastructure\Memory\InMemoryRoomInventory;
use Phil\LodgingBundle\Infrastructure\Messenger\PurgeEndedEventsHandler;
use Phil\LodgingBundle\Infrastructure\Scheduler\LodgingSchedule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\RecurringMessage;

#[CoversClass(LodgingSchedule::class)]
#[CoversClass(PurgeEndedEvents::class)]
#[CoversClass(PurgeEndedEventsHandler::class)]
#[CoversClass(PurgeCommand::class)]
final class PurgeTest extends TestCase
{
    public function testThePurgeRunsEveryPeriodFromTheUtcTime(): void
    {
        $messages = new LodgingSchedule('6 hours', '01:30')->getSchedule()->getRecurringMessages();

        self::assertCount(1, $messages);
        $message = $messages[0];
        self::assertSame('every 6 hours', (string) $message->getTrigger());
        self::assertSame(['2027-01-01 01:30:00', '2027-01-01 07:30:00'], $this->runs($message, '2027-01-01 00:00:00'));
        self::assertEquals([new PurgeEndedEvents()], iterator_to_array($message->getMessages($this->context($message)), false));
    }

    public function testTheDefaultIsOnceADayAtFourInTheMorningUtc(): void
    {
        $message = new LodgingSchedule()->getSchedule()->getRecurringMessages()[0];

        self::assertSame('every 1 day', (string) $message->getTrigger());
        self::assertSame(['2027-01-01 04:00:00', '2027-01-02 04:00:00'], $this->runs($message, '2027-01-01 00:00:00'));
        self::assertSame('phil_lodging', LodgingSchedule::NAME);
    }

    public function testTheHandlerPurgesTheEventsThatEnded(): void
    {
        [$lodging, $clock] = $this->world();
        $clock->modify('2027-07-13 00:00:00');

        self::assertSame(['gn'], new PurgeEndedEventsHandler($lodging)());
        self::assertSame([], new PurgeEndedEventsHandler($lodging)());
    }

    public function testTheCommandPurgesAndSaysHowMany(): void
    {
        [$lodging, $clock] = $this->world();
        $tester = new CommandTester(new Command('phil:lodging:purge', new PurgeCommand($lodging)));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('0 ended events purged.', $tester->getDisplay());

        $clock->modify('2027-07-13 00:00:00');

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('1 ended events purged.', $tester->getDisplay());
    }

    /**
     * @return array{Lodging, MockClock}
     */
    private function world(): array
    {
        $clock = new MockClock('2027-06-01 10:00:00 UTC');
        $lodging = new Lodging(new InMemoryLodgingStore(), new InMemoryRoomInventory(), $clock);
        $lodging->open('gn', '2027-06-13');

        return [$lodging, $clock];
    }

    /**
     * @return list<string>
     */
    private function runs(RecurringMessage $message, string $from): array
    {
        $utc = new DateTimeZone('UTC');
        $first = $message->getTrigger()->getNextRunDate(new DateTimeImmutable($from, $utc));
        self::assertNotNull($first);
        $second = $message->getTrigger()->getNextRunDate($first);
        self::assertNotNull($second);

        return [$first->setTimezone($utc)->format('Y-m-d H:i:s'), $second->setTimezone($utc)->format('Y-m-d H:i:s')];
    }

    private function context(RecurringMessage $message): MessageContext
    {
        return new MessageContext('phil_lodging', $message->getId(), $message->getTrigger(), new DateTimeImmutable('2027-01-01 04:00:00 UTC'));
    }
}
