<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Tests\Functional;

use Phil\AvailabilityBundle\Application\AbsenceDraft;
use Phil\AvailabilityBundle\Application\Contract\FeedStates;
use Phil\AvailabilityBundle\Application\Message\PurgeAvailability;
use Phil\AvailabilityBundle\Application\Message\RefreshHolidays;
use Phil\AvailabilityBundle\Application\SpecialDates;
use Phil\AvailabilityBundle\Domain\Repository\AbsenceRepository;
use Phil\AvailabilityBundle\Infrastructure\Console\PurgeCommand;
use Phil\AvailabilityBundle\Infrastructure\Console\RefreshHolidaysCommand;
use Phil\AvailabilityBundle\Infrastructure\Messenger\PurgeAvailabilityHandler;
use Phil\AvailabilityBundle\Infrastructure\Messenger\RefreshHolidaysHandler;
use Phil\AvailabilityBundle\Tests\Functional\App\NoFeed;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * The two tasks of the bundle, by their command and by their message.
 */
#[CoversClass(PurgeCommand::class)]
#[CoversClass(RefreshHolidaysCommand::class)]
#[CoversClass(PurgeAvailabilityHandler::class)]
#[CoversClass(RefreshHolidaysHandler::class)]
final class CommandsTest extends AvailabilityTestCase
{
    public function testTheFeedsAreReadWhenTheyAreDue(): void
    {
        $command = $this->command(RefreshHolidaysCommand::NAME);
        self::assertSame(Command::SUCCESS, $command->execute([]));
        self::assertStringContainsString('up to date', $command->getDisplay());
        self::assertSame(1, $this->service(NoFeed::class)->reads);

        $this->service(NoFeed::class)->fails = true;
        $this->clock()->sleep(86_400);
        self::assertSame(Command::FAILURE, $command->execute([]));
        self::assertStringContainsString('could not be read: 1', $command->getDisplay());
        self::assertStringNotContainsString('private-secret', $command->getDisplay());
    }

    public function testThePurgeSaysWhatItRemoved(): void
    {
        $this->old();
        $command = $this->command(PurgeCommand::NAME);

        self::assertSame(Command::SUCCESS, $command->execute([]));
        self::assertStringContainsString('Absences removed: 1. Special dates removed: 2.', $command->getDisplay());
    }

    public function testTheMessagesDoTheSame(): void
    {
        $this->old();
        $bus = $this->service(MessageBusInterface::class, 'messenger.default_bus');
        $bus->dispatch(new PurgeAvailability());
        $bus->dispatch(new RefreshHolidays());

        self::assertSame([], $this->service(AbsenceRepository::class)->of([$this->ana->id]));
        self::assertCount(1, $this->service(FeedStates::class)->load('quebec')->holidays ?? []);
    }

    private function old(): void
    {
        $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2026-01-05', '2026-01-06')));
        $this->service(SpecialDates::class)->set($this->ana->id, '2026-01-05', '2026-01-06', []);
    }

    private function command(string $name): CommandTester
    {
        self::assertNotNull(self::$kernel);

        return new CommandTester(new Application(self::$kernel)->find($name));
    }
}
