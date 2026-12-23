<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\UserBlocks;
use Phil\UserBlocksBundle\Application\Message\PurgeExpiredRestrictions;
use Phil\UserBlocksBundle\Infrastructure\Console\PurgeCommand;
use Phil\UserBlocksBundle\Infrastructure\Messenger\PurgeExpiredRestrictionsHandler;
use Phil\UserBlocksBundle\Infrastructure\Scheduler\UserBlocksSchedule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\RecurringMessage;

#[CoversClass(UserBlocksSchedule::class)]
#[CoversClass(PurgeExpiredRestrictions::class)]
#[CoversClass(PurgeExpiredRestrictionsHandler::class)]
#[CoversClass(PurgeCommand::class)]
final class PurgeTest extends TestCase
{
    public function testThePurgeRunsEveryPeriodFromTheUtcTime(): void
    {
        $messages = new UserBlocksSchedule('6 hours', '01:30')->getSchedule()->getRecurringMessages();

        self::assertCount(1, $messages);
        $message = $messages[0];
        self::assertSame('every 6 hours', (string) $message->getTrigger());
        self::assertSame(['2027-01-01 01:30:00', '2027-01-01 07:30:00'], $this->runs($message, '2027-01-01 00:00:00'));
        self::assertEquals([new PurgeExpiredRestrictions()], iterator_to_array($message->getMessages($this->context($message)), false));
    }

    public function testTheDefaultIsOnceADayAtFourInTheMorningUtc(): void
    {
        $message = new UserBlocksSchedule()->getSchedule()->getRecurringMessages()[0];

        self::assertSame('every 1 day', (string) $message->getTrigger());
        self::assertSame(['2027-01-01 04:00:00', '2027-01-02 04:00:00'], $this->runs($message, '2027-01-01 00:00:00'));
        self::assertSame('phil_user_blocks', UserBlocksSchedule::NAME);
    }

    public function testTheHandlerRemovesWhatEnded(): void
    {
        [$blocks, $clock] = $this->world();
        $clock->modify('+2 hours');

        self::assertSame(2, new PurgeExpiredRestrictionsHandler($blocks)());
        self::assertSame(0, new PurgeExpiredRestrictionsHandler($blocks)());
        self::assertCount(1, $blocks->restrictionsOf('member-1'));
    }

    public function testTheCommandRemovesWhatEndedAndSaysHowMany(): void
    {
        [$blocks, $clock] = $this->world();
        $tester = new CommandTester(new Command('phil:user-blocks:purge', new PurgeCommand($blocks)));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('0 ended measures and filters removed.', $tester->getDisplay());

        $clock->modify('+2 hours');

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('2 ended measures and filters removed.', $tester->getDisplay());
    }

    /**
     * @return array{UserBlocks, MockClock}
     */
    private function world(): array
    {
        $clock = new MockClock('2026-06-01 10:00:00 UTC');
        $blocks = new UserBlocks(new InMemoryUserBlocksStore(), $clock);
        $blocks->mute('member-1', 'member-2', new DateTimeImmutable('2026-06-01 11:00:00 UTC'));
        $blocks->ignore('member-1', 'member-3', new DateTimeImmutable('2026-06-01 11:30:00 UTC'));
        $blocks->block('member-1', 'member-4');

        return [$blocks, $clock];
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
        return new MessageContext('phil_user_blocks', $message->getId(), $message->getTrigger(), new DateTimeImmutable('2027-01-01 04:00:00 UTC'));
    }
}
