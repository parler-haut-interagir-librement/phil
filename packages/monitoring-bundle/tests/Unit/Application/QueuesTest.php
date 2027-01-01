<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Tests\Unit\Application;

use DateTimeImmutable;
use LogicException;
use Phil\MonitoringBundle\Application\Contract\QueueWaitReader;
use Phil\MonitoringBundle\Application\Queue\FailedMessage;
use Phil\MonitoringBundle\Application\Queue\Queues;
use Phil\MonitoringBundle\Application\Queue\QueueSummary;
use Phil\MonitoringBundle\Application\Queue\QueueWait;
use Phil\MonitoringBundle\Tests\Unit\Support\BrokenReceiver;
use Phil\MonitoringBundle\Tests\Unit\Support\FakeReceiver;
use Phil\MonitoringBundle\Tests\Unit\Support\FixedQueueWait;
use Phil\MonitoringBundle\Tests\Unit\Support\PlainReceiver;
use Phil\MonitoringBundle\Tests\Unit\Support\RecordingBus;
use Phil\MonitoringBundle\Tests\Unit\Support\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;

#[CoversClass(Queues::class)]
#[CoversClass(FailedMessage::class)]
#[CoversClass(QueueSummary::class)]
#[CoversClass(QueueWait::class)]
final class QueuesTest extends TestCase
{
    private FakeReceiver $failed;

    private FakeReceiver $async;

    private RecordingBus $bus;

    private Queues $queues;

    private Envelope $failure;

    protected function setUp(): void
    {
        $this->failure = new Envelope(new stdClass(), [
            new TransportMessageIdStamp(7),
            new SentToFailureTransportStamp('async'),
            new RedeliveryStamp(1, new DateTimeImmutable('2026-11-08 09:00:00 UTC')),
            new RedeliveryStamp(2, new DateTimeImmutable('2026-11-08 09:30:00 UTC')),
            new ErrorDetailsStamp(LogicException::class, 0, 'Jane Doe <jane@example.com> broke it'),
        ]);
        $this->failed = new FakeReceiver([$this->failure, new Envelope(new stdClass()), new Envelope(new stdClass(), [new TransportMessageIdStamp('x9')])]);
        $this->async = new FakeReceiver([new Envelope(new stdClass(), [new TransportMessageIdStamp('a1')])]);
        $this->bus = new RecordingBus();
        $receivers = new ServiceLocator([
            'async' => fn (): ReceiverInterface => $this->async,
            'failed' => fn (): ReceiverInterface => $this->failed,
            'sync' => static fn (): ReceiverInterface => new PlainReceiver(),
            'odd' => static fn (): object => new stdClass(),
        ]);
        $this->queues = new Queues($receivers, ['async', 'failed', 'sync', 'odd', 'missing'], ['failed', 'odd'], $this->bus);
    }

    public function testTheOverviewCountsWhatCanBeCounted(): void
    {
        self::assertEquals([
            new QueueSummary('async', false, 1),
            new QueueSummary('failed', true, 3),
            new QueueSummary('sync', false, null),
            new QueueSummary('odd', true, null),
            new QueueSummary('missing', false, null),
        ], $this->queues->overview());
        self::assertSame(['failed', 'odd'], $this->queues->failureTransports());
    }

    public function testTheOverviewMeasuresTheWaitOfTheTransportsGivenAReader(): void
    {
        $readers = new ServiceLocator([
            'async' => static fn (): QueueWaitReader => new FixedQueueWait(new QueueWait(1080, 240)),
            'failed' => static fn (): QueueWaitReader => new FixedQueueWait(null),
            'odd' => static fn (): object => new stdClass(),
        ]);
        $queues = new Queues(new ServiceLocator(['async' => fn (): ReceiverInterface => $this->async]), ['async', 'failed', 'odd', 'missing'], ['failed'], $this->bus, $readers);

        self::assertEquals([
            new QueueSummary('async', false, 1, true, new QueueWait(1080, 240)),
            new QueueSummary('failed', true, null, true),
            new QueueSummary('odd', false, null),
            new QueueSummary('missing', false, null),
        ], $queues->overview());
    }

    public function testATransportThatCannotBeReadLeavesTheOthersShown(): void
    {
        $error = new RuntimeException('No such transport.');
        $unread = new RuntimeException('No such table.');
        $receivers = new ServiceLocator([
            'broken' => static fn (): ReceiverInterface => new BrokenReceiver(),
            'unbuilt' => static fn (): ReceiverInterface => throw $error,
            'async' => fn (): ReceiverInterface => $this->async,
        ]);
        $wait = new QueueWait(60, 0);
        $readers = new ServiceLocator([
            'broken' => static fn (): QueueWaitReader => new FixedQueueWait($wait),
            'async' => static fn (): QueueWaitReader => new class($unread) implements QueueWaitReader {
                public function __construct(
                    private readonly RuntimeException $exception,
                ) {
                }

                public function wait(): ?QueueWait
                {
                    throw $this->exception;
                }
            },
        ]);
        $logger = new RecordingLogger();
        $queues = new Queues($receivers, ['broken', 'unbuilt', 'async'], [], $this->bus, $readers, $logger);

        self::assertEquals([
            new QueueSummary('broken', false, null, true, $wait, countFailed: true),
            new QueueSummary('unbuilt', false, null, countFailed: true),
            new QueueSummary('async', false, 1, waitFailed: true),
        ], $queues->overview());
        self::assertSame(['broken', 'unbuilt', 'async'], array_map(static fn (array $log): mixed => $log[2]['transport'] ?? null, $logger->logs));
        self::assertSame(['error', 'The transport {transport} could not be read.', ['transport' => 'unbuilt', 'exception' => $error]], $logger->logs[1]);
        self::assertSame($unread, $logger->logs[2][2]['exception'] ?? null);
        self::assertTrue(new Queues($receivers, ['broken'], [], $this->bus)->overview()[0]->countFailed, 'Without a logger, the page is still shown.');
    }

    public function testTheFailedMessagesOfATransportThatCannotBeReadAreUnknownRatherThanNone(): void
    {
        $receivers = new ServiceLocator([
            'broken' => fn (): ReceiverInterface => new BrokenReceiver([$this->failure]),
            'unbuilt' => static fn (): ReceiverInterface => throw new RuntimeException('No such transport.'),
        ]);
        $logger = new RecordingLogger();
        $queues = new Queues($receivers, ['broken', 'unbuilt'], ['broken', 'unbuilt'], $this->bus, logger: $logger);

        self::assertNull($queues->failed('broken', 50));
        self::assertNull($queues->failed('unbuilt', 50));
        self::assertSame(['broken', 'unbuilt'], array_map(static fn (array $log): mixed => $log[2]['transport'] ?? null, $logger->logs));
        self::assertNull(new Queues($receivers, ['broken'], ['broken'], $this->bus)->failed('broken', 50));
    }

    public function testTheFailedMessagesOfAFailureTransportWithoutTheirContent(): void
    {
        self::assertEquals([
            new FailedMessage('7', stdClass::class, LogicException::class, 'async', 2, new DateTimeImmutable('2026-11-08 09:30:00 UTC')),
            new FailedMessage('x9', stdClass::class, null, null, 0, null),
        ], $this->queues->failed('failed', 50));
        self::assertSame([50], $this->failed->limits);
        self::assertSame([], $this->queues->failed('async', 50));
        self::assertSame([], $this->queues->failed('odd', 50));
        self::assertSame([], $this->async->limits);

        $this->queues->failed('failed', 0);
        self::assertSame([50, 1], $this->failed->limits);
    }

    /**
     * @param list<int> $counts the retry counts of the stamps, in their order
     */
    #[TestWith([[1, 2, 3, 0], 3], 'moved after three retries')]
    #[TestWith([[1, 2, 0, 1], 2], 'retried once in the failure transport')]
    #[TestWith([[1, 2, 0, 1, 0], 1], 'failed again and moved again')]
    #[TestWith([[0], 0], 'moved without a retry')]
    #[TestWith([[], 0], 'never redelivered')]
    #[TestWith([[1, 2], 2], 'not moved')]
    public function testTheRetriesAreThoseOfTheTransportTheMessageFailedOn(array $counts, int $retries): void
    {
        $envelope = new Envelope(new stdClass(), [new TransportMessageIdStamp(7), ...array_map(static fn (int $count): RedeliveryStamp => new RedeliveryStamp($count), $counts)]);

        self::assertSame($retries, FailedMessage::fromEnvelope($envelope)?->retries);
    }

    public function testAMessageWithoutStampsIsListedBare(): void
    {
        self::assertEquals(new FailedMessage('x', stdClass::class, null, null, 0, null), FailedMessage::fromEnvelope(new Envelope(new stdClass(), [new TransportMessageIdStamp('x')])));
        self::assertNull(FailedMessage::fromEnvelope(new Envelope(new stdClass())));
    }

    public function testARetriedMessageGoesBackToItsTransportAndLeavesTheFailureTransport(): void
    {
        self::assertTrue($this->queues->retry('failed', '7'));
        self::assertCount(1, $this->bus->dispatched);
        self::assertSame($this->failure->getMessage(), $this->bus->dispatched[0]->getMessage());
        self::assertSame(['async'], $this->bus->dispatched[0]->last(TransportNamesStamp::class)?->getTransportNames());
        self::assertSame([$this->failure], $this->failed->rejected);
    }

    public function testAMessageWithoutItsTransportIsRoutedAgain(): void
    {
        $envelope = new Envelope(new stdClass(), [new TransportMessageIdStamp(8)]);
        $this->failed->envelopes = [$envelope];

        self::assertTrue($this->queues->retry('failed', '8'));
        self::assertSame([], $this->bus->dispatched[0]->all());
    }

    public function testARemovedMessageLeavesTheFailureTransport(): void
    {
        self::assertTrue($this->queues->remove('failed', '7'));
        self::assertSame([$this->failure], $this->failed->rejected);
        self::assertSame([], $this->bus->dispatched);
    }

    public function testOnlyAFailedMessageOfAFailureTransportIsRetriedOrRemoved(): void
    {
        self::assertFalse($this->queues->retry('failed', '9'));
        self::assertFalse($this->queues->remove('failed', '9'));
        self::assertFalse($this->queues->retry('async', 'a1'));
        self::assertFalse($this->queues->remove('async', 'a1'));
        self::assertFalse($this->queues->remove('odd', '7'));
        self::assertTrue($this->queues->isFailureTransport('failed'));
        self::assertFalse($this->queues->isFailureTransport('async'));
        self::assertSame([], $this->failed->rejected);
        self::assertSame([], $this->async->rejected);
        self::assertSame([], $this->bus->dispatched);
    }
}
