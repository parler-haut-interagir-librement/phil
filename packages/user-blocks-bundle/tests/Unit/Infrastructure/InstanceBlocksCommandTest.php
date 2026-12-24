<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Tests\Unit\Infrastructure;

use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocksBundle\Application\InstanceBlocks;
use Phil\UserBlocksBundle\Infrastructure\Console\InstanceBlocksCommand;
use Phil\UserBlocksBundle\Infrastructure\Memory\InMemoryInstanceBlocksStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(InstanceBlocksCommand::class)]
final class InstanceBlocksCommandTest extends TestCase
{
    private InstanceBlocks $instance;

    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->instance = new InstanceBlocks(new InMemoryInstanceBlocksStore(), new MockClock('2026-12-21 10:00:00'));
        $this->tester = new CommandTester(new Command('phil:user-blocks:instance', new InstanceBlocksCommand($this->instance)));
    }

    public function testAMeasureIsTakenListedThenRemoved(): void
    {
        self::assertSame(Command::SUCCESS, $this->tester->execute(['kind' => 'domain', 'target' => 'spam.example']));
        self::assertStringContainsString('Measure taken for every member.', $this->tester->getDisplay());
        self::assertSame(RestrictionLevel::Mute, $this->instance->on(Target::domain('spam.example'))?->level);

        self::assertSame(Command::SUCCESS, $this->tester->execute(['kind' => 'group', 'target' => 'trolls', '--level' => 'ignore']));
        self::assertSame(RestrictionLevel::Ignore, $this->instance->on(Target::group('trolls'))?->level);

        self::assertSame(Command::SUCCESS, $this->tester->execute([]));
        self::assertMatchesRegularExpression('/Kind\s+Target\s+Level\s+Since/', $this->tester->getDisplay());
        self::assertMatchesRegularExpression('/domain\s+spam\.example\s+mute\s+2026-12-21 10:00/', $this->tester->getDisplay());
        self::assertMatchesRegularExpression('/group\s+trolls\s+ignore/', $this->tester->getDisplay());

        self::assertSame(Command::SUCCESS, $this->tester->execute(['kind' => 'domain', 'target' => 'spam.example', '--remove' => true]));
        self::assertStringContainsString('Measure removed.', $this->tester->getDisplay());
        self::assertSame(Command::SUCCESS, $this->tester->execute(['kind' => 'domain', 'target' => 'spam.example', '--remove' => true]));
        self::assertStringContainsString('The instance held no measure on it.', $this->tester->getDisplay());
        self::assertCount(1, $this->instance->all());
    }

    public function testAKindWithoutTargetLists(): void
    {
        self::assertSame(Command::SUCCESS, $this->tester->execute(['kind' => 'domain']));
        self::assertSame([], $this->instance->all());
    }

    public function testAMeasureTheInstanceDoesNotTakeIsRefused(): void
    {
        foreach ([
            [['kind' => 'member', 'target' => 'member-1'], 'a member is left to moderation'],
            [['kind' => 'planet', 'target' => 'mars'], 'a member is left to moderation'],
            [['kind' => 'domain', 'target' => 'spam.example', '--level' => 'block'], 'only a member blocks'],
            [['kind' => 'domain', 'target' => 'spam.example', '--level' => 'shout'], 'only a member blocks'],
            [['kind' => 'domain', 'target' => ''], 'domain'],
        ] as [$input, $message]) {
            self::assertSame(Command::INVALID, $this->tester->execute($input));
            self::assertStringContainsString($message, (string) preg_replace('/\s+/', ' ', $this->tester->getDisplay()));
        }

        self::assertSame([], $this->instance->all());
    }
}
