<?php

declare(strict_types=1);

namespace Phil\CircuitBreaker\Tests\Unit;

use DateTimeImmutable;
use Phil\CircuitBreaker\CallOutcome;
use Phil\CircuitBreaker\CircuitBreaker;
use Phil\CircuitBreaker\CircuitKey;
use Phil\CircuitBreaker\CircuitPolicy;
use Phil\CircuitBreaker\CircuitState;
use Phil\CircuitBreaker\Event\CircuitClosed;
use Phil\CircuitBreaker\Event\CircuitHalfOpened;
use Phil\CircuitBreaker\Event\CircuitOpened;
use Phil\CircuitBreaker\Event\CircuitTransition;
use Phil\CircuitBreaker\Tests\Unit\Fixture\InMemoryCircuitStore;
use Phil\CircuitBreaker\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\CircuitBreaker\Tests\Unit\Fixture\SwitchableOverride;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(CircuitBreaker::class)]
#[CoversClass(CircuitOpened::class)]
#[CoversClass(CircuitHalfOpened::class)]
#[CoversClass(CircuitClosed::class)]
final class CircuitTransitionTest extends TestCase
{
    private MockClock $clock;

    private InMemoryCircuitStore $store;

    private SwitchableOverride $override;

    private RecordingDispatcher $events;

    private CircuitBreaker $breaker;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-01-01T00:00:00+00:00');
        $this->store = new InMemoryCircuitStore();
        $this->override = new SwitchableOverride();
        $this->events = new RecordingDispatcher();
        $this->breaker = new CircuitBreaker(CircuitKey::of('http.payments'), CircuitPolicy::of(50, 2, 60, 30, 2), $this->store, $this->override, $this->clock, $this->events);
    }

    private function dispatched(): int
    {
        return \count($this->events->events);
    }

    /**
     * @return list<string> each transition as `previous>state@seconds`
     */
    private function transitions(): array
    {
        return array_map(static function (object $event): string {
            self::assertInstanceOf(CircuitTransition::class, $event);
            self::assertSame('http.payments', $event->key->value);

            return $event->previous->value.'>'.$event->state->value.'@'.$event->at->format('i:s');
        }, $this->events->events);
    }

    public function testEachChangeOfTheCycleIsDispatchedOnce(): void
    {
        $this->breaker->recordFailure();
        self::assertSame([], $this->transitions(), 'one failure under the minimum of calls opens nothing');

        $this->breaker->recordFailure();
        self::assertSame(1, $this->dispatched());

        $this->clock->sleep(30);
        self::assertTrue($this->breaker->isAvailable());
        self::assertTrue($this->breaker->isAvailable());
        self::assertSame(CircuitState::HalfOpen, $this->breaker->state());
        self::assertSame(2, $this->dispatched(), 'the change is dispatched once, by the call that stored it');

        $this->breaker->recordSuccess();
        self::assertSame(2, $this->dispatched(), 'one trial success of two closes nothing');

        $this->clock->sleep(1);
        $this->breaker->recordSuccess();
        self::assertSame([CircuitOpened::class, CircuitHalfOpened::class, CircuitClosed::class], array_map(static fn (object $event): string => $event::class, $this->events->events));
        self::assertSame(['closed>open@00:00', 'open>half_open@00:30', 'half_open>closed@00:31'], $this->transitions());
    }

    public function testAFailedTrialOpensTheCircuitAgain(): void
    {
        $this->breaker->recordFailure();
        $this->breaker->recordFailure();

        $this->clock->sleep(30);
        $this->breaker->isAvailable();
        $this->breaker->recordFailure();

        self::assertSame(['closed>open@00:00', 'open>half_open@00:30', 'half_open>open@00:30'], $this->transitions());
    }

    public function testACallRecordedAfterTheOpenDurationDispatchesBothChanges(): void
    {
        $this->breaker->recordFailure();
        $this->breaker->recordFailure();

        $this->clock->sleep(45);
        $saves = $this->store->saves;
        $this->breaker->record(CallOutcome::failed());

        self::assertSame(['closed>open@00:00', 'open>half_open@00:45', 'half_open>open@00:45'], $this->transitions());
        self::assertSame($saves + 1, $this->store->saves, 'both changes are stored at once');
    }

    public function testANewWindowIsNoChange(): void
    {
        $this->breaker->recordSuccess();
        $this->clock->sleep(61);
        $this->breaker->recordSuccess();
        $this->breaker->isAvailable();

        self::assertSame([], $this->transitions());
    }

    public function testAnOverrideDispatchesNothing(): void
    {
        $this->override->forcedOpen = true;
        $this->breaker->recordFailure();
        $this->breaker->recordFailure();

        self::assertFalse($this->breaker->isAvailable());
        self::assertSame([], $this->transitions());
    }

    public function testWithoutADispatcherTheBreakerStillTurns(): void
    {
        $breaker = new CircuitBreaker(CircuitKey::of('http.payments'), CircuitPolicy::of(50, 2, 60, 30), $this->store, $this->override, $this->clock);
        $breaker->recordFailure();
        $breaker->recordFailure();

        self::assertSame(CircuitState::Open, $breaker->state());
    }

    public function testAnEventKeepsWhatItWasGiven(): void
    {
        $at = new DateTimeImmutable('2026-01-01T00:00:30+00:00');
        $key = CircuitKey::of('http.search');
        $events = [new CircuitOpened($key, CircuitState::HalfOpen, $at), new CircuitHalfOpened($key, CircuitState::Open, $at), new CircuitClosed($key, CircuitState::HalfOpen, $at)];

        self::assertSame([CircuitState::Open, CircuitState::HalfOpen, CircuitState::Closed], array_map(static fn (CircuitTransition $event): CircuitState => $event->state, $events));
        self::assertSame([CircuitState::HalfOpen, CircuitState::Open, CircuitState::HalfOpen], array_map(static fn (CircuitTransition $event): CircuitState => $event->previous, $events));

        foreach ($events as $event) {
            self::assertSame([$key, $at], [$event->key, $event->at]);
        }
    }
}
