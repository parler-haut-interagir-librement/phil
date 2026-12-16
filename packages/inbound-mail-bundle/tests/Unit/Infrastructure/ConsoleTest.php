<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Infrastructure;

use Phil\InboundMailBundle\Application\InboundMailReceiver;
use Phil\InboundMailBundle\Application\ScreeningPolicy;
use Phil\InboundMailBundle\Domain\RawMessage;
use Phil\InboundMailBundle\Domain\Routing\Route;
use Phil\InboundMailBundle\Domain\Routing\Router;
use Phil\InboundMailBundle\Infrastructure\Console\FetchCommand;
use Phil\InboundMailBundle\Infrastructure\Console\ReplayCommand;
use Phil\InboundMailBundle\Infrastructure\Memory\InMemoryRawMessageStore;
use Phil\InboundMailBundle\Tests\Unit\Fixture\Handlers;
use Phil\InboundMailBundle\Tests\Unit\Fixture\Mail;
use Phil\InboundMailBundle\Tests\Unit\Fixture\RecordingHandler;
use Phil\InboundMailBundle\Tests\Unit\Fixture\ScriptedMailbox;
use Phil\MimeReader\MimeReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(ReplayCommand::class)]
#[CoversClass(FetchCommand::class)]
final class ConsoleTest extends TestCase
{
    private InMemoryRawMessageStore $store;

    private RecordingHandler $handler;

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->store = new InMemoryRawMessageStore();
        $this->handler = new RecordingHandler();
        $this->clock = new MockClock('2026-12-04 10:00:00', 'UTC');
    }

    public function testReplayByKey(): void
    {
        $delivered = $this->receiver()->receive(Mail::raw(), ['support@example.com']);
        $tester = $this->replay(['keys' => [$delivered->key, str_repeat('f', 64)]]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame($delivered->key." delivered\n".str_repeat('f', 64)." ignored\n", $tester->getDisplay());
        self::assertCount(2, $this->handler->deliveries, 'processed again, as asked');
    }

    public function testReplayTheMessagesNeverProcessed(): void
    {
        $receiver = $this->receiver();
        $old = $receiver->keep(Mail::raw(['Message-ID' => '<old@x>']), ['support@example.com']);
        $edge = $receiver->keep(Mail::raw(['Message-ID' => '<edge@x>']), ['support@example.com']);
        $this->clock->modify('+15 minutes');
        $young = $receiver->keep(Mail::raw(['Message-ID' => '<young@x>']), ['support@example.com']);
        $receiver->process($edge->key);
        $this->clock->modify('+1 second');

        $tester = $this->replay(['--unprocessed' => true]);
        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame($old->key." delivered\n", $tester->getDisplay(), 'a message younger than the delay may be in a worker');
        self::assertFalse($this->store->isProcessed($young->key));

        self::assertSame($young->key." delivered\n", $this->replay(['--unprocessed' => true, '--older-than' => 'PT0S', '--limit' => '1000'])->getDisplay());
        self::assertSame('', $this->replay(['--unprocessed' => true])->getDisplay());
    }

    public function testReplayTakesTheLimit(): void
    {
        $receiver = $this->receiver();

        foreach (['a', 'b'] as $id) {
            $receiver->keep(Mail::raw(['Message-ID' => '<'.$id.'@x>']), ['support@example.com']);
            $this->clock->modify('+1 second');
        }

        $this->clock->modify('+1 hour');
        self::assertSame(1, substr_count($this->replay(['--unprocessed' => true, '--limit' => '1'])->getDisplay(), 'delivered'));
    }

    public function testWhatReplayRefuses(): void
    {
        foreach ([
            ['--unprocessed' => true, 'keys' => [str_repeat('a', 64)]],
            ['--unprocessed' => true, '--older-than' => '15 minutes'],
            ['--unprocessed' => true, '--limit' => '0'],
            ['--unprocessed' => true, '--limit' => '1001'],
            ['--unprocessed' => true, '--limit' => 'ten'],
            ['--unprocessed' => true, '--limit' => '0100'],
            ['--unprocessed' => true, '--limit' => '-1'],
        ] as $input) {
            self::assertSame(Command::INVALID, $this->replay($input)->getStatusCode(), (string) json_encode($input));
        }

        self::assertStringContainsString('Give keys or --unprocessed, not both.', $this->replay(['--unprocessed' => true, 'keys' => ['k']])->getDisplay());
        self::assertStringContainsString('--older-than is an ISO 8601 duration and --limit a number from 1 to 1000.', $this->replay(['--unprocessed' => true, '--limit' => '0'])->getDisplay());
    }

    public function testAReplayThatFailsAgainGoesOnWithTheOthers(): void
    {
        $receiver = $this->receiver();
        $first = $receiver->keep(Mail::raw(['Message-ID' => '<a@x>']), ['support@example.com']);
        $second = $receiver->keep(Mail::raw(['Message-ID' => '<b@x>']), ['support@example.com']);
        $this->handler->fail = true;

        $tester = $this->replay(['keys' => [$first->key, $second->key]]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertSame($first->key." failed: RuntimeException\n".$second->key." delivered\n", $tester->getDisplay());
    }

    public function testFetchKeepsMarksReadAndProcesses(): void
    {
        $mailbox = new ScriptedMailbox(['7' => Mail::raw(), '8' => Mail::raw(['Message-ID' => '<m2@x>', 'To' => 'nobody@example.com'])]);
        $tester = $this->fetch($mailbox, [], verbose: true);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame(['7', '8'], $mailbox->acknowledged);
        self::assertSame(50, $mailbox->limit);
        self::assertCount(1, $this->handler->deliveries);
        $key = RawMessage::keyOf('m1@example.org', [], Mail::raw());
        self::assertStringContainsString($key." delivered\n", $tester->getDisplay());
        self::assertStringContainsString(" unrouted\n", $tester->getDisplay());

        $again = $this->fetch(new ScriptedMailbox(['9' => Mail::raw()]), ['--limit' => '3'], verbose: true);
        self::assertSame(Command::SUCCESS, $again->getStatusCode());
        self::assertSame($key." duplicate\n", $again->getDisplay());
        self::assertCount(1, $this->handler->deliveries);
        self::assertSame('', $this->fetch(new ScriptedMailbox(['9' => Mail::raw()]))->getDisplay(), 'quiet without -v');
    }

    public function testAFailedHandlerLeavesTheMessageToReplay(): void
    {
        $this->handler->fail = true;
        $mailbox = new ScriptedMailbox(['7' => Mail::raw(), '8' => Mail::raw(['Message-ID' => '<m2@x>'])]);
        $tester = $this->fetch($mailbox);
        $key = RawMessage::keyOf('m1@example.org', [], Mail::raw());

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertSame(['7', '8'], $mailbox->acknowledged, 'marked read once kept');
        self::assertSame($key." failed, to replay: RuntimeException\n", $tester->getDisplay());
        self::assertFalse($this->store->isProcessed($key));
        self::assertCount(1, $this->handler->deliveries);

        self::assertSame(Command::SUCCESS, $this->fetch(new ScriptedMailbox(['9' => Mail::raw()]))->getStatusCode(), 'fetched again, it is processed');
        self::assertSame(2, $this->deliveries());
    }

    public function testAMessageTheStoreRefusesIsMarkedRead(): void
    {
        $mailbox = new ScriptedMailbox(['7' => str_repeat('a', 4097)]);
        $tester = $this->fetch($mailbox);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertSame(['7'], $mailbox->acknowledged);
        self::assertSame("The message 7 is refused: A message is kept up to 4096 bytes.\n", $tester->getDisplay());
    }

    public function testAMailboxThatFails(): void
    {
        $tester = $this->fetch(new ScriptedMailbox(['7' => Mail::raw()], fail: true));

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertSame("The mailbox could not be read: The IMAP server closed the connection.\n", $tester->getDisplay());
        self::assertCount(1, $this->handler->deliveries, 'what was read before is kept');
    }

    public function testTheLimitOfAFetch(): void
    {
        foreach (['0', '1001', 'x', '-1'] as $limit) {
            $mailbox = new ScriptedMailbox([]);
            self::assertSame(Command::INVALID, $this->fetch($mailbox, ['--limit' => $limit])->getStatusCode(), $limit);
            self::assertNull($mailbox->limit);
        }

        $mailbox = new ScriptedMailbox([]);
        $this->fetch($mailbox, ['--limit' => '1000']);
        self::assertSame(1000, $mailbox->limit);
        self::assertSame("--limit is a number from 1 to 1000.\n", $this->fetch(new ScriptedMailbox([]), ['--limit' => '0'])->getDisplay());
    }

    private function deliveries(): int
    {
        return \count($this->handler->deliveries);
    }

    /**
     * @param array<string, mixed> $input
     */
    private function replay(array $input): CommandTester
    {
        $tester = new CommandTester(new ReplayCommand($this->receiver(), $this->store, $this->clock));
        $tester->execute($input, ['decorated' => false]);

        return $tester;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function fetch(ScriptedMailbox $mailbox, array $input = [], bool $verbose = false): CommandTester
    {
        $tester = new CommandTester(new FetchCommand($mailbox, $this->receiver()));
        $tester->execute($input, ['decorated' => false, 'verbosity' => $verbose ? OutputInterface::VERBOSITY_VERBOSE : OutputInterface::VERBOSITY_NORMAL]);

        return $tester;
    }

    private function receiver(): InboundMailReceiver
    {
        return new InboundMailReceiver(
            new MimeReader(),
            $this->store,
            new Router([new Route('support', 'support@example.com', 'h')]),
            new ScreeningPolicy(['mx.example.com']),
            new Handlers(['h' => $this->handler]),
            $this->clock,
            4096,
        );
    }
}
