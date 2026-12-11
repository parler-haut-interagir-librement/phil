<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Infrastructure;

use Phil\WebmentionBundle\Application\Retention;
use Phil\WebmentionBundle\Infrastructure\Console\PurgeCommand;
use Phil\WebmentionBundle\Infrastructure\Memory\InMemoryMentionStore;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(Retention::class)]
#[CoversClass(PurgeCommand::class)]
final class RetentionTest extends TestCase
{
    private InMemoryMentionStore $store;

    protected function setUp(): void
    {
        $this->store = new InMemoryMentionStore();
        $this->store->save(Web::mention('https://source.example/1', id: str_repeat('a', 32), time: '2026-11-04 09:59:59')->unreachable());
        $this->store->save(Web::mention('https://source.example/2', id: str_repeat('b', 32), time: '2026-11-04 10:00:00')->unreachable());
        $this->store->save(Web::mention('https://source.example/3', id: str_repeat('c', 32), time: '2026-12-01 10:00:00')->unreachable());
    }

    public function testADiscardedMentionIsKeptThirtyDaysByDefault(): void
    {
        self::assertSame(1, new Retention($this->store, new MockClock(Web::at('2026-12-04 10:00:00')))->purge());
        self::assertNull($this->store->find(str_repeat('a', 32)));
        self::assertNotNull($this->store->find(str_repeat('b', 32)));
        self::assertSame(30, Retention::DEFAULT_DAYS);
    }

    public function testTheRetentionIsConfigured(): void
    {
        self::assertSame(3, new Retention($this->store, new MockClock(Web::at('2026-12-04 10:00:01')), 3)->purge());
    }

    public function testTheCommandTellsHowManyWereErased(): void
    {
        $command = new Command('phil:webmention:purge');
        $command->setCode(new PurgeCommand(new Retention($this->store, new MockClock(Web::at('2026-12-04 10:00:00')))));

        $tester = new CommandTester($command);

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('1 mentions erased.', $tester->getDisplay());
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('0 mentions erased.', $tester->getDisplay());
    }
}
