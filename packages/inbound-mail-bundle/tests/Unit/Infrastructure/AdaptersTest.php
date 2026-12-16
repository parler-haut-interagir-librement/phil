<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Infrastructure;

use DateInterval;
use DateTimeImmutable;
use Phil\InboundMailBundle\Application\InboundMailReceiver;
use Phil\InboundMailBundle\Application\ScreeningPolicy;
use Phil\InboundMailBundle\Domain\RawMessage;
use Phil\InboundMailBundle\Domain\Routing\Route;
use Phil\InboundMailBundle\Domain\Routing\Router;
use Phil\InboundMailBundle\Infrastructure\Console\IncinerateCommand;
use Phil\InboundMailBundle\Infrastructure\Console\ReceiveCommand;
use Phil\InboundMailBundle\Infrastructure\Memory\InMemoryRawMessageStore;
use Phil\InboundMailBundle\Infrastructure\Webhook\InboundMailConsumer;
use Phil\InboundMailBundle\Infrastructure\Webhook\RawMimeRequestParser;
use Phil\InboundMailBundle\Tests\Unit\Fixture\Handlers;
use Phil\InboundMailBundle\Tests\Unit\Fixture\Mail;
use Phil\InboundMailBundle\Tests\Unit\Fixture\RecordingHandler;
use Phil\MimeReader\MimeReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RemoteEvent\RemoteEvent;
use Symfony\Component\Webhook\Exception\RejectWebhookException;

#[CoversClass(ReceiveCommand::class)]
#[CoversClass(IncinerateCommand::class)]
#[CoversClass(RawMimeRequestParser::class)]
#[CoversClass(InboundMailConsumer::class)]
final class AdaptersTest extends TestCase
{
    private const string SECRET = 'a webhook secret of 32 bytes!!!!';

    private InMemoryRawMessageStore $store;

    private RecordingHandler $handler;

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->store = new InMemoryRawMessageStore();
        $this->handler = new RecordingHandler();
        $this->clock = new MockClock('2026-12-04 10:00:00', 'UTC');
    }

    public function testTheReceiveCommand(): void
    {
        $tester = $this->receive(Mail::raw(), ['--recipient' => ['support@example.com']]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertCount(1, $this->handler->deliveries);
        self::assertSame(['support@example.com'], $this->handler->deliveries[0]->message->recipients);

        $tester = $this->receive(Mail::raw(), ['--recipient' => ['support@example.com']], verbose: true);
        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame('duplicate '.RawMessage::keyOf('m1@example.org', ['support@example.com'], '')."\n", $tester->getDisplay());
    }

    public function testTheReceiveCommandReadsTheAddresseesWithoutRecipients(): void
    {
        self::assertSame(Command::SUCCESS, $this->receive(Mail::raw())->getStatusCode());
        self::assertCount(1, $this->handler->deliveries);
    }

    public function testTheExitCodesForTheMailServer(): void
    {
        self::assertSame(ReceiveCommand::EX_NOUSER, $this->receive(Mail::raw(), ['--recipient' => ['nobody@example.com']])->getStatusCode());

        $tester = $this->receive(Mail::raw(), ['--recipient' => ['nobody']], decorated: true);
        self::assertSame(ReceiveCommand::EX_DATAERR, $tester->getStatusCode());
        self::assertSame(new OutputFormatter(true)->format('<error>An envelope recipient is an email address.</error>')."\n", $tester->getDisplay());

        $this->handler->fail = true;
        $tester = $this->receive(Mail::raw(['Message-ID' => '<m2@x>']), ['--recipient' => ['support@example.com']], decorated: true);
        self::assertSame(ReceiveCommand::EX_TEMPFAIL, $tester->getStatusCode());
        self::assertSame(new OutputFormatter(true)->format('<error>The message could not be processed; the mail server will try again: RuntimeException</error>')."\n", $tester->getDisplay());
    }

    public function testTheReceiveCommandReadsNoMoreThanItsLimit(): void
    {
        $raw = Mail::raw();
        $raw .= str_repeat('x', 4096 - \strlen($raw));

        self::assertSame(Command::SUCCESS, $this->receive($raw, ['--recipient' => ['support@example.com']])->getStatusCode());

        $tester = $this->receive($raw.'x', ['--recipient' => ['support@example.com']]);
        self::assertSame(ReceiveCommand::EX_DATAERR, $tester->getStatusCode());
        self::assertSame("The message is larger than the 4096 bytes kept.\n", $tester->getDisplay());

        $stdin = fopen('php://memory', 'r+');
        \assert(\is_resource($stdin));
        fwrite($stdin, $raw.'xyz');
        rewind($stdin);
        new CommandTester(new ReceiveCommand($this->receiver(), 4096, $stdin))->execute([]);
        self::assertSame(4097, ftell($stdin), 'one byte past the limit is read, no more');
    }

    public function testTheStreamOfTheInputWithoutStandardInput(): void
    {
        $tester = new CommandTester(new ReceiveCommand($this->receiver(), 4096));
        $tester->setInputs([Mail::raw()]);

        self::assertSame(Command::SUCCESS, $tester->execute(['--recipient' => ['support@example.com']], ['interactive' => false]));
        self::assertSame('Help', $this->handler->deliveries[0]->message->subject);
        self::assertSame('phil:inbound-mail:receive', new ReceiveCommand($this->receiver(), 4096)->getName());
    }

    public function testTheIncinerateCommand(): void
    {
        $this->store->add(new RawMessage(str_repeat('a', 64), 'old', [], new DateTimeImmutable('2026-11-03 09:59:59 UTC')));
        $this->store->add(new RawMessage(str_repeat('b', 64), 'new', [], new DateTimeImmutable('2026-11-04 10:00:00 UTC')));

        $command = new IncinerateCommand($this->store, $this->clock, new DateInterval('P30D'));
        $tester = new CommandTester($command);

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame("1 raw message(s) incinerated.\n", $tester->getDisplay());
        self::assertNull($this->store->get(str_repeat('a', 64)));
        self::assertNotNull($this->store->get(str_repeat('b', 64)));
        self::assertSame('phil:inbound-mail:incinerate', $command->getName());
    }

    public function testTheWebhookKeepsTheMessageAndSendsItsKeyAlone(): void
    {
        $raw = Mail::raw();
        $event = $this->parser()->parse($this->request($raw, 'support@example.com, sales@example.com'), self::SECRET);
        $key = RawMessage::keyOf('m1@example.org', ['support@example.com', 'sales@example.com'], $raw);

        self::assertInstanceOf(RemoteEvent::class, $event);
        self::assertEquals(new RemoteEvent('received', $key, ['key' => $key]), $event);
        self::assertSame(['support@example.com', 'sales@example.com'], $this->store->get($key)?->recipients);
        self::assertSame(0, $this->deliveries(), 'kept, not processed');

        new InboundMailConsumer($this->receiver())->consume($event);
        self::assertSame(1, $this->deliveries());

        $again = $this->parser()->parse($this->request($raw, 'support@example.com, sales@example.com'), self::SECRET);
        self::assertInstanceOf(RemoteEvent::class, $again);
        self::assertEquals(new RemoteEvent('duplicate', $key, ['key' => $key]), $again);
        new InboundMailConsumer($this->receiver())->consume($again);
        self::assertSame(1, $this->deliveries(), 'a duplicate is not processed');
    }

    public function testTheWebhookWithoutRecipients(): void
    {
        $event = $this->parser()->parse($this->request(Mail::raw(), ' ', contentType: 'Message/RFC822 ; charset=utf-8'), self::SECRET);
        $this->assertInstanceOf(RemoteEvent::class, $event);

        self::assertSame([], $this->store->get($event->getId())?->recipients);
    }

    public function testTheSignatureIsChecked(): void
    {
        $raw = Mail::raw();
        $now = $this->clock->now()->getTimestamp();

        $this->assertRejected(401, 'The signature is missing or malformed.', $this->request($raw, '', signature: ''));
        $this->assertRejected(401, 'The signature is missing or malformed.', $this->request($raw, '', signature: 't='.$now.',v1=abc'));
        $this->assertRejected(401, 'The signature is wrong.', $this->request($raw, '', signature: $this->signature($raw, 'other@example.com', $now)));
        $this->assertRejected(401, 'The signature is wrong.', $this->request($raw, '', signature: $this->signature($raw, '', $now, 'another secret of thirty-two b!!')));
        $this->assertRejected(401, 'The signature is wrong.', $this->request($raw, '', signature: 't='.$now.',v1='.hash_hmac('sha256', $now."\n\n".$raw, self::SECRET)));
        $this->assertRejected(401, 'The signature is too old or from the future.', $this->request($raw, '', signature: $this->signature($raw, '', $now - 301)));
        $this->assertRejected(401, 'The signature is too old or from the future.', $this->request($raw, '', signature: $this->signature($raw, '', $now + 301)));

        $this->assertRejected(401, 'The signature is missing or malformed.', $this->request($raw, '', signature: 'x'.$this->signature($raw, '', $now)));

        self::assertInstanceOf(RemoteEvent::class, $this->parser()->parse($this->request($raw, '', signature: ' '.$this->signature($raw, '', $now - 300).' '), self::SECRET));
        self::assertInstanceOf(RemoteEvent::class, $this->parser()->parse($this->request(Mail::raw(['Message-ID' => '<m2@x>']), '', signature: $this->signature(Mail::raw(['Message-ID' => '<m2@x>']), '', $now + 300)), self::SECRET));
    }

    public function testWhatTheWebhookRefuses(): void
    {
        $raw = Mail::raw();
        $this->assertRejected(415, 'The body is a message/rfc822.', $this->request($raw, '', contentType: 'text/plain'));
        $this->assertRejected(415, 'The body is a message/rfc822.', $this->request($raw, '', contentType: null));
        $this->assertRejected(400, 'An envelope recipient is an email address.', $this->request($raw, 'nobody'));
        $this->assertRejected(413, 'A message is received up to 4096 bytes.', $this->request($raw.str_repeat('x', 4097 - \strlen($raw)), ''));
        $this->assertRejected(406, 'Request does not match.', Request::create('/', 'GET'));

        try {
            $this->parser()->parse($this->request($raw, ''), str_repeat('s', 31));
            self::fail('A short secret is refused.');
        } catch (RejectWebhookException $rejectWebhookException) {
            self::assertSame(500, $rejectWebhookException->getStatusCode());
            self::assertSame('The secret of the inbound mail webhook is at least 32 bytes.', $rejectWebhookException->getMessage());
        }
    }

    public function testTheLargestMessageTheWebhookTakes(): void
    {
        $raw = Mail::raw();
        $raw .= str_repeat('x', 4096 - \strlen($raw));

        self::assertInstanceOf(RemoteEvent::class, $this->parser()->parse($this->request($raw, ''), self::SECRET));
    }

    private function assertRejected(int $status, string $message, Request $request): void
    {
        try {
            $this->parser()->parse($request, self::SECRET);
            self::fail('The request is refused: '.$message);
        } catch (RejectWebhookException $rejectWebhookException) {
            self::assertSame($status, $rejectWebhookException->getStatusCode());
            self::assertSame($message, $rejectWebhookException->getMessage());
        }
    }

    private function request(string $raw, string $recipients, ?string $signature = null, ?string $contentType = 'message/rfc822'): Request
    {
        $request = Request::create('/webhook/phil_inbound_mail', 'POST', content: $raw);
        $request->headers->remove('Content-Type');

        if (null !== $contentType) {
            $request->headers->set('Content-Type', $contentType);
        }

        $request->headers->set(RawMimeRequestParser::RECIPIENTS_HEADER, $recipients);
        $request->headers->set(RawMimeRequestParser::SIGNATURE_HEADER, $signature ?? $this->signature($raw, $recipients, $this->clock->now()->getTimestamp()));

        return $request;
    }

    private function signature(string $raw, string $recipients, int $time, string $secret = self::SECRET): string
    {
        return 't='.$time.',v1='.hash_hmac('sha256', $time."\n".$recipients."\n".$raw, hash_hkdf('sha256', $secret, 32, RawMimeRequestParser::KEY_LABEL));
    }

    private function parser(): RawMimeRequestParser
    {
        return new RawMimeRequestParser($this->receiver(), $this->clock, 4096);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function receive(string $raw, array $options = [], bool $verbose = false, bool $decorated = false): CommandTester
    {
        $stdin = fopen('php://memory', 'r+');
        \assert(\is_resource($stdin));
        fwrite($stdin, $raw);
        rewind($stdin);

        $tester = new CommandTester(new ReceiveCommand($this->receiver(), 4096, $stdin));
        $tester->execute($options, ['interactive' => false, 'decorated' => $decorated, 'verbosity' => $verbose ? OutputInterface::VERBOSITY_VERBOSE : OutputInterface::VERBOSITY_NORMAL]);

        return $tester;
    }

    private function deliveries(): int
    {
        return \count($this->handler->deliveries);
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
