<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Infrastructure;

use Phil\BounceParser\BounceParser;
use Phil\NewsletterBundle\Application\Bounces\BounceHandler;
use Phil\NewsletterBundle\Application\Handler\FetchBouncesHandler;
use Phil\NewsletterBundle\Infrastructure\Console\FetchBouncesCommand;
use Phil\NewsletterBundle\Infrastructure\Site\ConfiguredSite;
use Phil\NewsletterBundle\Tests\Unit\Fixture\Newsletter;
use Phil\NewsletterBundle\Tests\Unit\Fixture\ScriptedMailbox;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `bounces.imap` without `bounces.verp` is accepted, and the command that reads the mailbox warns that its reports
 * change no subscriber.
 */
#[CoversClass(FetchBouncesCommand::class)]
final class FetchBouncesCommandTest extends TestCase
{
    public function testTheCommandWarnsWhenTheReturnPathIsNotSigned(): void
    {
        [$tester] = $this->tester(false);

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        // The block wraps at 120 columns.
        $display = (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
        self::assertStringContainsString('[WARNING] bounces.verp is off: the reports of the bounce mailbox name no signed delivery, change no subscriber and are set aside for review. Turn bounces.verp on with bounces.imap.', $display);
        self::assertStringContainsString('0 messages of the bounce mailbox were handled.', $tester->getDisplay());
    }

    public function testTheCommandDoesNotWarnWithASignedReturnPath(): void
    {
        foreach (['bounces.verp on' => [true], 'by default' => []] as $case => $verp) {
            [$tester, $mailbox] = $this->tester(...$verp);
            self::assertSame(Command::SUCCESS, $tester->execute([]), $case);
            self::assertSame(100, $mailbox->limit, 'The messages read at most, by default.');
            self::assertStringNotContainsString('WARNING', $tester->getDisplay(), $case);
            self::assertStringContainsString('0 messages of the bounce mailbox were handled.', $tester->getDisplay(), $case);
        }
    }

    /**
     * @return array{CommandTester, ScriptedMailbox}
     */
    private function tester(bool ...$verp): array
    {
        $newsletter = new Newsletter();
        $bounces = new BounceHandler(new BounceParser(), $newsletter->subscribers, $newsletter->deliveries, $newsletter->suppressions, $newsletter->subscriptions, new ConfiguredSite(), $newsletter->clock);
        $mailbox = new ScriptedMailbox([]);
        $command = new FetchBouncesCommand(new FetchBouncesHandler($mailbox, $bounces), ...$verp);
        $application = new Application();
        $application->addCommand($command);

        return [new CommandTester($application->find('phil:newsletter:fetch-bounces')), $mailbox];
    }
}
