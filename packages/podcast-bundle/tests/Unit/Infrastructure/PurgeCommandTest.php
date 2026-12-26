<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Infrastructure;

use Phil\PodcastBundle\Application\Downloads;
use Phil\PodcastBundle\Infrastructure\Console\PurgeCommand;
use Phil\PodcastBundle\Tests\Unit\Fixture\WorldTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(PurgeCommand::class)]
final class PurgeCommandTest extends WorldTestCase
{
    public function testTheDigestsOfThePastDaysAreDeleted(): void
    {
        $this->world->log->count('episode', '2027-03-19', 'a');
        $this->world->log->count('episode', '2027-03-20', 'a');

        $tester = new CommandTester(new Command(PurgeCommand::NAME, new PurgeCommand(new Downloads($this->world->log, $this->world->clock))));
        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('[OK] 1 digests deleted.', $tester->getDisplay());
    }
}
