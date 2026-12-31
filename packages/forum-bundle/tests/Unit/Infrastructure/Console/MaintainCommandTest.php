<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Infrastructure\Console;

use Phil\ForumBundle\Domain\Enum\TimerAction;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\ForumBundle\Infrastructure\Console\MaintainCommand;
use Phil\ForumBundle\Tests\Unit\Fixture\MergedBefore;
use Phil\ForumBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(MaintainCommand::class)]
final class MaintainCommandTest extends TestCase
{
    private World $world;

    private Thread $timed;

    private Thread $inactive;

    private Thread $voted;

    protected function setUp(): void
    {
        $this->world = new World();
        $this->world->forums->archiveAfter('course', 1);

        $this->inactive = $this->world->thread('ana', 'course');
        $this->timed = $this->world->thread();
        $this->voted = $this->world->thread();
        $this->world->votes->vote($this->voted->id(), 'bob');
        $this->world->repository->save(MergedBefore::of($this->world->thread(), $this->voted->id(), 'Former title'));
        $this->world->threads->schedule($this->timed->id(), 'mod', TimerAction::Close, $this->world->clock->now()->modify('+1 hour'));
        $this->world->clock->modify('+2 days');
    }

    public function testEveryPartRunsWhenNoneIsNamed(): void
    {
        $key = $this->voted->hotKey();
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('1 timers run, 1 threads archived, 3 Hot keys refreshed, 1 merged threads emptied.', $tester->getDisplay());
        self::assertTrue($this->world->fresh($this->timed)->isClosed());
        self::assertTrue($this->world->fresh($this->inactive)->isArchived());
        self::assertLessThan($key, $this->world->fresh($this->voted)->hotKey());
        self::assertSame(MaintainCommand::NAME, new Command(MaintainCommand::NAME, new MaintainCommand($this->world->maintenance))->getName());
    }

    public function testEachPartRunsAlone(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['--timers' => true]));
        self::assertStringContainsString('1 timers run, 0 threads archived, 0 Hot keys refreshed, 0 merged threads emptied.', $tester->getDisplay());
        self::assertFalse($this->world->fresh($this->inactive)->isArchived());

        self::assertSame(Command::SUCCESS, $tester->execute(['--archive' => true]));
        self::assertStringContainsString('0 timers run, 1 threads archived, 0 Hot keys refreshed, 0 merged threads emptied.', $tester->getDisplay());

        self::assertSame(Command::SUCCESS, $tester->execute(['--keys' => true, '--limit' => '2']));
        self::assertStringContainsString('0 timers run, 0 threads archived, 2 Hot keys refreshed, 0 merged threads emptied.', $tester->getDisplay());

        self::assertSame(Command::SUCCESS, $tester->execute(['--merged' => true]));
        self::assertStringContainsString('0 timers run, 0 threads archived, 0 Hot keys refreshed, 1 merged threads emptied.', $tester->getDisplay());
    }

    public function testOnlyTheNamedPartRuns(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['--archive' => true]));
        self::assertStringContainsString('0 timers run, 1 threads archived, 0 Hot keys refreshed, 0 merged threads emptied.', $tester->getDisplay());
        self::assertSame(Command::SUCCESS, $tester->execute(['--keys' => true]));
        self::assertStringContainsString('0 timers run, 0 threads archived, 3 Hot keys refreshed, 0 merged threads emptied.', $tester->getDisplay());
        self::assertFalse($this->world->fresh($this->timed)->isClosed());
    }

    public function testTwoPartsRunTogether(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['--timers' => true, '--keys' => true]));
        self::assertStringContainsString('1 timers run, 0 threads archived, 3 Hot keys refreshed, 0 merged threads emptied.', $tester->getDisplay());
    }

    public function testALimitOutOfBoundsIsInvalid(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::INVALID, $tester->execute(['--limit' => '1001']));
        self::assertStringContainsString('A batch handles 1 to 1000 rows.', $tester->getDisplay());
        self::assertFalse($this->world->fresh($this->timed)->isClosed());
    }

    public function testEachPartHandlesFiveHundredThreadsByDefault(): void
    {
        $world = new World();

        for ($i = 0; $i < 501; ++$i) {
            $world->thread('mod');
        }

        $world->clock->modify('+1 day');

        $tester = $this->tester($world);

        self::assertSame(Command::SUCCESS, $tester->execute(['--keys' => true]));
        self::assertStringContainsString('500 Hot keys refreshed, 0 merged threads emptied.', $tester->getDisplay());
    }

    private function tester(?World $world = null): CommandTester
    {
        return new CommandTester(new Command(MaintainCommand::NAME, new MaintainCommand(($world ?? $this->world)->maintenance)));
    }
}
