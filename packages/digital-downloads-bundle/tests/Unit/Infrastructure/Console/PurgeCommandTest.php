<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Tests\Unit\Infrastructure\Console;

use Phil\DigitalDownloadsBundle\Infrastructure\Console\PurgeCommand;
use Phil\DigitalDownloadsBundle\Tests\Unit\Fixture\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

#[CoversClass(PurgeCommand::class)]
final class PurgeCommandTest extends TestCase
{
    public function testTheExpiredRequestsAreRemoved(): void
    {
        $web = new Web();
        $web->giveaways->request('zoe@example.org', 'sample');
        $web->clock->sleep(86_401);
        $web->giveaways->request('ada@example.org', 'sample');

        $output = new BufferedOutput();

        self::assertSame(Command::SUCCESS, new PurgeCommand($web->giveaways)(new SymfonyStyle(new ArrayInput([]), $output)));
        self::assertStringContainsString('1 requests removed.', $output->fetch());
        self::assertNull($web->claims->pending('zoe@example.org', 'sample'));
        self::assertNotNull($web->claims->pending('ada@example.org', 'sample'));
        self::assertSame('phil:digital-downloads:purge', PurgeCommand::NAME);
    }
}
