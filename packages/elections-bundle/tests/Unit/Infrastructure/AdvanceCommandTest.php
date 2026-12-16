<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Infrastructure;

use Phil\ElectionsBundle\Domain\Enum\ElectionPhase;
use Phil\ElectionsBundle\Infrastructure\Console\AdvanceCommand;
use Phil\ElectionsBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\BufferedOutput;

#[CoversClass(AdvanceCommand::class)]
final class AdvanceCommandTest extends TestCase
{
    public function testTheElectionsDueAreMovedAndCounted(): void
    {
        $world = new World();
        $first = $world->draft();
        $second = $world->draft();
        $world->elections->announce('boss', $first->id());
        $world->elections->announce('boss', $second->id());
        $world->clock->modify('2026-12-05 00:00:00 UTC');

        $command = new AdvanceCommand($world->cycle);
        $output = new BufferedOutput();

        self::assertSame(Command::SUCCESS, $command($output, 1));
        self::assertSame("1 elections moved.\n", $output->fetch());
        self::assertSame(Command::SUCCESS, $command($output));
        self::assertSame("1 elections moved.\n", $output->fetch());
        self::assertSame(ElectionPhase::Nominations, $world->store->find($second->id())?->phase());
        self::assertSame(Command::SUCCESS, $command($output));
        self::assertSame("0 elections moved.\n", $output->fetch());
    }
}
