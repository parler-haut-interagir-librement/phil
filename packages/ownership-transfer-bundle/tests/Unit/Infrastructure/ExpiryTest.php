<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Phil\OwnershipTransfer\InMemoryOwnerRegistry;
use Phil\OwnershipTransfer\InMemoryOwnershipTransferStore;
use Phil\OwnershipTransfer\OwnershipTransfers;
use Phil\OwnershipTransfer\ResourceRef;
use Phil\OwnershipTransferBundle\Application\Message\ExpireOffers;
use Phil\OwnershipTransferBundle\Infrastructure\Console\ExpireCommand;
use Phil\OwnershipTransferBundle\Infrastructure\Messenger\ExpireOffersHandler;
use Phil\OwnershipTransferBundle\Infrastructure\Scheduler\OwnershipTransferSchedule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\RecurringMessage;

#[CoversClass(OwnershipTransferSchedule::class)]
#[CoversClass(ExpireOffers::class)]
#[CoversClass(ExpireOffersHandler::class)]
#[CoversClass(ExpireCommand::class)]
final class ExpiryTest extends TestCase
{
    public function testTheExpiryRunsEveryPeriodFromTheUtcTime(): void
    {
        $messages = new OwnershipTransferSchedule('6 hours', '01:30')->getSchedule()->getRecurringMessages();

        self::assertCount(1, $messages);
        $message = $messages[0];
        self::assertSame('every 6 hours', (string) $message->getTrigger());
        self::assertSame(['2027-01-01 01:30:00', '2027-01-01 07:30:00'], $this->runs($message, '2027-01-01 00:00:00'));
        self::assertEquals([new ExpireOffers()], iterator_to_array($message->getMessages(new MessageContext('phil_ownership_transfer', $message->getId(), $message->getTrigger(), new DateTimeImmutable('2027-01-01 01:30:00 UTC'))), false));
    }

    public function testTheDefaultIsEveryHourFromMidnightUtc(): void
    {
        $message = new OwnershipTransferSchedule()->getSchedule()->getRecurringMessages()[0];

        self::assertSame('every 1 hour', (string) $message->getTrigger());
        self::assertSame(['2027-01-01 00:00:00', '2027-01-01 01:00:00'], $this->runs($message, '2026-12-31 23:30:00'));
        self::assertSame('phil_ownership_transfer', OwnershipTransferSchedule::NAME);
    }

    public function testTheHandlerEndsTheOffersWhoseTimeRanOut(): void
    {
        [$transfers, $clock] = $this->world();
        $clock->modify('+2 hours');

        self::assertSame(2, new ExpireOffersHandler($transfers)());
        self::assertSame(0, new ExpireOffersHandler($transfers)());
    }

    public function testTheCommandEndsThemAndSaysHowMany(): void
    {
        [$transfers, $clock] = $this->world();
        $tester = new CommandTester(new Command(ExpireCommand::NAME, new ExpireCommand($transfers)));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('0 offers expired.', $tester->getDisplay());

        $clock->modify('+2 hours');

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('2 offers expired.', $tester->getDisplay());
        self::assertSame('phil:ownership-transfer:expire', ExpireCommand::NAME);
    }

    /**
     * @return array{OwnershipTransfers, MockClock}
     */
    private function world(): array
    {
        $clock = new MockClock('2026-06-01 10:00:00 UTC');
        $owners = new InMemoryOwnerRegistry();
        $transfers = new OwnershipTransfers(new InMemoryOwnershipTransferStore(), $owners, $clock, lifetime: 'PT1H');

        foreach (['p1', 'p2'] as $page) {
            $owners->own(new ResourceRef('page', $page), 'member-1');
            $transfers->offer(new ResourceRef('page', $page), 'member-1', 'member-2');
        }

        return [$transfers, $clock];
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
}
