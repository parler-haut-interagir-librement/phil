<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Unit\Infrastructure\Console;

use DateTimeImmutable;
use Phil\BookmarksBundle\Infrastructure\Console\RemindCommand;
use Phil\BookmarksBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(RemindCommand::class)]
final class RemindCommandTest extends TestCase
{
    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();

        foreach (['1', '2'] as $id) {
            $bookmark = $this->world->add('ana', World::lesson($id));
            $this->world->bookmarks->remind('ana', $bookmark->id(), new DateTimeImmutable('2026-12-02 11:00 UTC'));
        }

        $this->world->clock->modify('+2 hours');
    }

    public function testTheRemindersDueAreSent(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('2 reminders sent.', $tester->getDisplay());
        self::assertCount(2, $this->world->events->take());
        self::assertSame(RemindCommand::NAME, new Command(RemindCommand::NAME, new RemindCommand($this->world->reminders))->getName());
    }

    public function testTheBatchIsBounded(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['--limit' => '1']));
        self::assertStringContainsString('1 reminders sent.', $tester->getDisplay());
        self::assertSame(Command::INVALID, $tester->execute(['--limit' => '0']));
        self::assertStringContainsString('A batch sends 1 to 1000 reminders.', $tester->getDisplay());
        self::assertSame(Command::INVALID, $tester->execute(['--limit' => '1001']));
    }

    private function tester(): CommandTester
    {
        return new CommandTester(new Command(RemindCommand::NAME, new RemindCommand($this->world->reminders)));
    }
}
