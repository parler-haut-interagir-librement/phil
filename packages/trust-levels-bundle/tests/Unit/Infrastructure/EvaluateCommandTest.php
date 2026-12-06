<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Unit\Infrastructure;

use Phil\TrustLevelsBundle\Infrastructure\Console\EvaluateCommand;
use Phil\TrustLevelsBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(EvaluateCommand::class)]
final class EvaluateCommandTest extends TestCase
{
    public function testTheMembersNamedAreEvaluated(): void
    {
        $world = new World()->acts('member-1', 2)->acts('member-2', 0);
        $tester = $this->tester($world);

        self::assertSame(Command::SUCCESS, $tester->execute(['members' => ['member-1', 'member-2']]));
        self::assertSame("member-1: newcomer → basic\nmember-2: unchanged\n", $tester->getDisplay());
        self::assertSame('basic', $world->trust->levelOf('member-1'));
    }

    public function testAMemberTheLibraryRefusesFailsTheCommandAndTheOthersAreEvaluated(): void
    {
        $world = new World()->acts('someone@example.com', 1)->acts('member-2', 1);
        $tester = $this->tester($world);

        self::assertSame(Command::FAILURE, $tester->execute(['members' => ['someone@example.com', 'member-2']]));
        self::assertStringContainsString('someone@example.com: A member is a stable identifier', $tester->getDisplay());
        self::assertStringContainsString('member-2: newcomer → basic', $tester->getDisplay());
    }

    public function testEveryMemberIsEvaluatedWhenNoneIsNamed(): void
    {
        $world = new World()->acts('member-1', 2)->acts('member-2', 0)->acts('member-3', 1);
        $tester = $this->tester($world);

        self::assertSame(Command::SUCCESS, $tester->execute(['--batch' => '2']));
        self::assertStringContainsString('3 members evaluated, 2 changed level, 0 skipped.', $tester->getDisplay());
        self::assertSame([[null, 2], ['member-2', 2]], $world->activities->pages);
    }

    public function testARunWithSkippedMembersFails(): void
    {
        $world = new World()->acts('someone@example.com', 1);
        $tester = $this->tester($world);

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('0 members evaluated, 0 changed level, 1 skipped.', $tester->getDisplay());
        self::assertSame([[null, 500]], $world->activities->pages);
    }

    private function tester(World $world): CommandTester
    {
        return new CommandTester(new Command('phil:trust-levels:evaluate', new EvaluateCommand($world->evaluations)));
    }
}
