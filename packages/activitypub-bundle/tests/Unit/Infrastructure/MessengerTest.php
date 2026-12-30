<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Infrastructure;

use Closure;
use Phil\ActivitypubBundle\Application\Delivery\CurrentTexts;
use Phil\ActivitypubBundle\Application\Delivery\Deliverer;
use Phil\ActivitypubBundle\Application\Delivery\Delivery;
use Phil\ActivitypubBundle\Application\Delivery\ServerWatch;
use Phil\ActivitypubBundle\Application\InstancePolicy;
use Phil\ActivitypubBundle\Application\Publisher;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\PublishedObject;
use Phil\ActivitypubBundle\Domain\ValueObject\ServerFailure;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryObjectStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryServerFailureStore;
use Phil\ActivitypubBundle\Infrastructure\Messenger\DeliverActivity;
use Phil\ActivitypubBundle\Infrastructure\Messenger\DeliverActivityHandler;
use Phil\ActivitypubBundle\Infrastructure\Messenger\MessengerDeliveryQueue;
use Phil\ActivitypubBundle\Tests\Fixtures\Actors;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use Phil\ActivitypubBundle\Tests\Fixtures\RecordingBus;
use Phil\ActivitypubBundle\Tests\Fixtures\RecordingTransport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

#[CoversClass(DeliverActivity::class)]
#[CoversClass(DeliverActivityHandler::class)]
#[CoversClass(MessengerDeliveryQueue::class)]
#[CoversClass(ServerFailure::class)]
#[CoversClass(ServerWatch::class)]
final class MessengerTest extends TestCase
{
    private const string INBOX = 'https://remote.example/inbox';

    private RecordingBus $bus;

    /** @var list<string> */
    private array $logged = [];

    private InMemoryServerFailureStore $failures;

    private MockClock $clock;

    private RecordingTransport $transport;

    private InMemoryObjectStore $objects;

    protected function setUp(): void
    {
        $this->bus = new RecordingBus();
        $this->logged = [];
        $this->failures = new InMemoryServerFailureStore();
        $this->clock = new MockClock(Federation::at());
        $this->transport = new RecordingTransport();
        $this->objects = new InMemoryObjectStore();
    }

    public function testATextDeletedWhileItWaitedIsNotSent(): void
    {
        $text = $this->text('Before');
        $body = json_encode(Publisher::creation($text)->toJsonLd(), \JSON_THROW_ON_ERROR);
        $this->objects->save($text->delete(Federation::at()));

        $this->handle(202, 1, body: $body);

        self::assertSame([], $this->transport->posts);
        self::assertSame([], $this->bus->envelopes);
    }

    public function testATextCorrectedWhileItWaitedIsSentAndTriedAgainAsItIsNow(): void
    {
        $body = json_encode(Publisher::creation($this->text('Before'))->toJsonLd(), \JSON_THROW_ON_ERROR);
        $this->objects->save($this->text('After'));

        $this->handle(null, 1, body: $body);

        $again = $this->bus->envelopes[0]->getMessage();
        self::assertInstanceOf(DeliverActivity::class, $again);
        self::assertStringContainsString('After', $again->body);
        self::assertStringNotContainsString('Before', $again->body);
        self::assertSame($again->body, $this->transport->posts[0][2]);
    }

    public function testADeliveryIsQueuedOnItsTransport(): void
    {
        $this->queue()->enqueue(new Delivery(Address::of(self::INBOX), Address::of(Federation::LOCAL), '{}', ['remote.example']));

        self::assertCount(1, $this->bus->envelopes);
        self::assertEquals(new DeliverActivity(self::INBOX, Federation::LOCAL, '{}', ['remote.example'], 0), $this->bus->envelopes[0]->getMessage());
        self::assertSame(['federation'], $this->bus->envelopes[0]->last(TransportNamesStamp::class)?->getTransportNames());
        self::assertNull($this->bus->envelopes[0]->last(DelayStamp::class));
    }

    public function testAnActorBlockedSinceIsLeftAloneWhereverItsInboxIs(): void
    {
        $policy = new InstancePolicy(['spam.example', 'bad.example']);

        $this->handle(202, policy: $policy, servers: ['spam.example', 'bad.example']);
        self::assertSame([], $this->transport->posts);

        $this->handle(202, policy: $policy, servers: ['spam.example', 'other.example']);
        self::assertCount(1, $this->transport->posts);
    }

    public function testADelayIsWrittenInMilliseconds(): void
    {
        $this->queue()->dispatch(new DeliverActivity(self::INBOX, Federation::LOCAL, '{}', ['remote.example']), 60);

        self::assertSame(60_000, $this->bus->envelopes[0]->last(DelayStamp::class)?->getDelay());
    }

    public function testADeliveryThatArrivesEndsTheSilence(): void
    {
        $this->silentSince('2026-12-06 12:00:00', '2026-12-06 13:00:00');
        $this->handle(202);

        self::assertCount(1, $this->transport->posts);
        self::assertSame([self::INBOX, '{}'], [$this->transport->posts[0][0], $this->transport->posts[0][2]]);
        self::assertSame([], $this->bus->envelopes);
        self::assertSame([], $this->logged);
        self::assertNull($this->failures->find('remote.example'));
    }

    public function testARefusalIsAnAnswer(): void
    {
        $this->silentSince('2026-12-06 12:00:00', '2026-12-06 13:00:00');
        $this->handle(404);

        self::assertSame([], $this->bus->envelopes);
        self::assertSame(['info An ActivityPub delivery was refused. remote.example'], $this->logged);
        self::assertNull($this->failures->find('remote.example'));
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function waits(): iterable
    {
        foreach ([60, 300, 1800, 7200, 21_600, 43_200, 86_400, 86_400, 86_400] as $tries => $wait) {
            yield 'after the try '.($tries + 1) => [$tries, $wait];
        }
    }

    #[DataProvider('waits')]
    public function testASilentServerIsTriedLaterAndLater(int $tries, int $wait): void
    {
        $this->handle(null, $tries);

        self::assertCount(1, $this->bus->envelopes);
        self::assertEquals(new DeliverActivity(self::INBOX, Federation::LOCAL, '{}', ['remote.example'], $tries + 1), $this->bus->envelopes[0]->getMessage());
        $delay = $this->bus->envelopes[0]->last(DelayStamp::class)?->getDelay();
        self::assertGreaterThanOrEqual($wait * 1000, $delay);
        self::assertLessThanOrEqual($wait * 1100, $delay);
        self::assertSame([], $this->logged);
        self::assertEquals(new ServerFailure(Federation::at(), Federation::at()), $this->failures->find('remote.example'));
    }

    public function testTheTenthTryIsTheLast(): void
    {
        $this->handle(503, 9);

        self::assertSame([], $this->bus->envelopes);
        self::assertSame(['warning An ActivityPub delivery was dropped after its last try. remote.example'], $this->logged);
        self::assertInstanceOf(ServerFailure::class, $this->failures->find('remote.example'));
    }

    public function testNoLoggerIsNeeded(): void
    {
        $this->handle(503, 9, logged: false);
        $this->handle(404, logged: false);

        self::assertSame([], $this->bus->envelopes);
    }

    public function testTheSilenceKeepsItsBeginning(): void
    {
        $this->silentSince('2026-12-06 12:00:00', '2026-12-06 13:00:00');
        $this->handle(null);

        self::assertEquals(new ServerFailure(Federation::at('2026-12-06 12:00:00'), Federation::at()), $this->failures->find('remote.example'));
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function silences(): iterable
    {
        yield 'dead, tried a moment ago' => ['2026-11-30 12:00:00', '2026-12-06 12:00:01', true];
        yield 'dead, a day after the last try' => ['2026-11-30 12:00:00', '2026-12-06 12:00:00', false];
        yield 'silent for less than seven days' => ['2026-11-30 12:00:01', '2026-12-07 11:59:00', false];
    }

    #[DataProvider('silences')]
    public function testADeadServerIsTriedOnceADay(string $since, string $lastTry, bool $dead): void
    {
        $this->silentSince($since, $lastTry);
        self::assertSame($dead, $this->watch()->isDead('remote.example'));

        $this->handle(202);

        self::assertCount($dead ? 0 : 1, $this->transport->posts);
        self::assertSame([], $this->bus->envelopes);
    }

    public function testAnUnknownServerIsAlive(): void
    {
        self::assertFalse($this->watch()->isDead('remote.example'));
        $this->watch()->answered('remote.example');
        self::assertNull($this->failures->find('remote.example'));
    }

    public function testTheDaysAreConfigurable(): void
    {
        $this->silentSince('2026-12-06 12:00:00', '2026-12-07 11:00:00');

        self::assertTrue(new ServerWatch($this->failures, $this->clock, 1)->isDead('remote.example'));
        self::assertFalse(new ServerWatch($this->failures, $this->clock, 2)->isDead('remote.example'));
    }

    public function testAServerBlockedMeanwhileReceivesNothing(): void
    {
        $this->handle(202, policy: new InstancePolicy(['remote.example']));

        self::assertSame([], $this->transport->posts);
        self::assertSame([], $this->bus->envelopes);
    }

    public function testAnActorGoneSinceSaysNothingOfTheServer(): void
    {
        $this->silentSince('2026-12-06 12:00:00', '2026-12-06 13:00:00');
        $this->handle(202, actor: 'https://example.com/actors/gone');

        self::assertSame([], $this->transport->posts);
        self::assertSame([], $this->bus->envelopes);
        self::assertInstanceOf(ServerFailure::class, $this->failures->find('remote.example'));
    }

    private function silentSince(string $since, string $lastTry): void
    {
        $this->failures->save('remote.example', new ServerFailure(Federation::at($since), Federation::at($lastTry)));
    }

    private function watch(): ServerWatch
    {
        return new ServerWatch($this->failures, $this->clock);
    }

    /**
     * @param non-empty-list<string> $servers
     */
    private function handle(?int $status, int $tries = 0, InstancePolicy $policy = new InstancePolicy(), string $actor = Federation::LOCAL, bool $logged = true, array $servers = ['remote.example'], string $body = '{}'): void
    {
        $this->transport = new RecordingTransport($status);
        $logger = new class($this->log(...)) extends AbstractLogger {
            /**
             * @param Closure(string): void $log
             */
            public function __construct(
                private readonly Closure $log,
            ) {
            }

            /**
             * @param array<array-key, mixed> $context
             */
            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                ($this->log)(\sprintf('%s %s %s', \is_string($level) ? $level : '', $message, \is_string($context['server'] ?? null) ? $context['server'] : ''));
            }
        };
        $deliverer = new Deliverer(new Actors(Federation::local()), Federation::knock(), $this->transport);
        new DeliverActivityHandler($deliverer, $this->watch(), $policy, $this->queue(), new CurrentTexts($this->objects, $this->clock), $logged ? $logger : null)(new DeliverActivity(self::INBOX, $actor, $body, $servers, $tries));
    }

    private function text(string $content): PublishedObject
    {
        $id = Address::of(Federation::LOCAL.'/objects/1');

        return new PublishedObject($id, Address::of(Federation::LOCAL), ['id' => $id->value, 'type' => 'Note', 'content' => $content, 'to' => [Activity::PUBLIC]], true, Federation::at());
    }

    private function log(string $line): void
    {
        $this->logged[] = $line;
    }

    private function queue(): MessengerDeliveryQueue
    {
        return new MessengerDeliveryQueue($this->bus, 'federation');
    }
}
