<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Unit\Application;

use Closure;
use LogicException;
use Phil\Reputation\Entry;
use Phil\Reputation\EntryType;
use Phil\Reputation\Event\ReputationChanged;
use Phil\Reputation\Event\SerialVotingDetected;
use Phil\Reputation\Exception\InvalidReputation;
use Phil\Reputation\Exception\ReputationExceptionInterface;
use Phil\Reputation\Exception\SelfRecognitionRefused;
use Phil\Reputation\InMemoryReputationStore;
use Phil\Reputation\RecognitionKind;
use Phil\Reputation\ReputationChange;
use Phil\Reputation\ReputationRules;
use Phil\ReputationBundle\Application\EventBuffer;
use Phil\ReputationBundle\Application\HeldEvents;
use Phil\ReputationBundle\Application\NoMemberLocks;
use Phil\ReputationBundle\Application\NoTransaction;
use Phil\ReputationBundle\Application\Recognitions;
use Phil\ReputationBundle\Tests\Unit\Fixture\Dispatcher;
use Phil\ReputationBundle\Tests\Unit\Fixture\Log;
use Phil\ReputationBundle\Tests\Unit\Fixture\WatchedTransaction;
use Phil\ReputationBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(Recognitions::class)]
#[CoversClass(EventBuffer::class)]
#[CoversClass(HeldEvents::class)]
#[CoversClass(NoMemberLocks::class)]
#[CoversClass(NoTransaction::class)]
final class RecognitionsTest extends TestCase
{
    public function testARecognitionCountsOnceAndIsWithdrawnExactly(): void
    {
        $world = new World();

        self::assertSame(10, $world->recognitions->recognize('helpful', 'bob', 'ada', 'answer:1')?->delta());
        $world->recognitions->recognize('helpful', 'bob', 'ada', 'answer:1');
        self::assertCount(1, $world->dispatcher->events);
        self::assertSame(11, $world->standings->of('ada')->points);
        self::assertSame(-10, $world->recognitions->retract('helpful', 'bob', 'ada', 'answer:1')?->delta());
        self::assertSame(1, $world->standings->of('ada')->points);
    }

    public function testTheSignalsToTheAuthorAreWorthNoPoints(): void
    {
        $world = new World();
        $world->recognitions->markNotHelpful('bob', 'ada', 'answer:1');
        self::assertSame(['answer:1' => 1], $world->reputation->notHelpfulOf('ada'));

        $world->recognitions->withdrawNotHelpful('bob', 'ada', 'answer:1');
        self::assertSame([], $world->reputation->notHelpfulOf('ada'));
        self::assertSame([], $world->dispatcher->events);
    }

    /**
     * @param Closure(Recognitions): mixed $change
     */
    #[DataProvider('changes')]
    public function testEveryChangeRunsUnderTheLockThenInATransactionThenTellsItsEvents(Closure $change): void
    {
        $watched = new WatchedTransaction();
        $world = new World(locks: $watched, transaction: $watched);
        $world->store->add(new Entry('given', EntryType::Recognition, 'ada', 10, true, 'bob', $world->clock->now(), '2026-12-26', kind: 'helpful', subject: 'answer:9'));
        $world->dispatcher->listener = static function () use ($watched): void {
            $watched->steps[] = 'event';
        };
        $change($world->recognitions);

        self::assertSame(['lock ada', 'begin', 'commit', 'release'], \array_slice($watched->steps, 0, 4));
        self::assertSame([], array_diff(\array_slice($watched->steps, 4), ['event']));
    }

    /**
     * @return iterable<string, array{Closure(Recognitions): mixed}>
     */
    public static function changes(): iterable
    {
        yield 'recognize' => [static fn (Recognitions $recognitions): mixed => $recognitions->recognize('helpful', 'bob', 'ada', 'answer:1')];
        yield 'retract' => [static fn (Recognitions $recognitions): mixed => $recognitions->retract('helpful', 'bob', 'ada', 'answer:1')];
        yield 'correct' => [static fn (Recognitions $recognitions): mixed => $recognitions->correct('ada', 5, 'mod', 'Thanks')];
        yield 'mark' => [static function (Recognitions $recognitions): void {
            $recognitions->markNotHelpful('bob', 'ada', 'answer:1');
        }];
        yield 'withdraw' => [static function (Recognitions $recognitions): void {
            $recognitions->withdrawNotHelpful('bob', 'ada', 'answer:1');
        }];
        yield 'forget' => [static fn (Recognitions $recognitions): mixed => $recognitions->forget('ada')];
    }

    public function testSerialVotingAnnulsTheDayAndSaysItInOrder(): void
    {
        $world = new World(rules: new ReputationRules([new RecognitionKind('helpful', 10)], serialThreshold: 3));

        foreach (['answer:1', 'answer:2', 'answer:3'] as $subject) {
            $world->recognitions->recognize('helpful', 'bob', 'ada', $subject);
        }

        self::assertSame(1, $world->standings->of('ada')->points);
        self::assertSame([ReputationChanged::class, ReputationChanged::class, SerialVotingDetected::class, ReputationChanged::class], $world->dispatcher->classes());
    }

    public function testACorrectionCarriesItsReason(): void
    {
        $world = new World();
        $world->recognitions->correct('ada', 20, 'mod', "Two answers\nmerged\tinto one");

        self::assertSame("Two answers\nmerged\tinto one", $world->reputation->historyOf('ada')[0]->reason);
        $this->expectException(SelfRecognitionRefused::class);
        $world->recognitions->correct('ada', 20, 'ada', 'For me');
    }

    /**
     * PostgreSQL stores no NUL byte: refused before the database is, whoever calls.
     */
    #[DataProvider('controls')]
    public function testAReasonWithAControlCharacterIsRefused(string $control): void
    {
        $world = new World();
        $this->expectException(InvalidReputation::class);
        $world->recognitions->correct('ada', 20, 'mod', 'Merged'.$control.'answers');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function controls(): iterable
    {
        yield 'NUL' => ["\0"];
        yield 'backspace' => ["\x08"];
        yield 'vertical tab' => ["\x0B"];
        yield 'escape' => ["\x1B"];
        yield 'unit separator' => ["\x1F"];
        yield 'delete' => ["\x7F"];
    }

    public function testAChangeThatFailsTellsNothing(): void
    {
        $watched = new WatchedTransaction();
        $world = new World(locks: $watched);

        try {
            $world->recognitions->recognize('unknown', 'bob', 'ada', 'answer:1');
            self::fail('An unknown kind is refused.');
        } catch (ReputationExceptionInterface) {
            self::assertSame(['lock ada', 'release'], $watched->steps);
            self::assertSame([], $world->dispatcher->events);
        }
    }

    /**
     * The change is committed: a listener in error neither hides it nor keeps the other events back.
     */
    public function testAListenerInErrorKeepsNoOtherEventBack(): void
    {
        $world = new World(rules: new ReputationRules([new RecognitionKind('helpful', 10)], serialThreshold: 2));
        $world->recognitions->recognize('helpful', 'bob', 'ada', 'answer:1');
        $world->standings->of('ada');
        $world->dispatcher->events = [];
        $world->dispatcher->listener = static function (object $event): never {
            throw new LogicException('Down for '.$event::class);
        };

        self::assertInstanceOf(ReputationChange::class, $world->recognitions->recognize('helpful', 'bob', 'ada', 'answer:2'));
        self::assertSame([
            ['error', 'A listener of the event {event} failed.', SerialVotingDetected::class, 'Down for '.SerialVotingDetected::class],
            ['error', 'A listener of the event {event} failed.', ReputationChanged::class, 'Down for '.ReputationChanged::class],
        ], array_map(static fn (array $line): array => [$line[0], $line[1], $line[2]['event'] ?? null, ($line[2]['exception'] ?? null) instanceof LogicException ? $line[2]['exception']->getMessage() : null], $world->log->lines));
        self::assertSame([SerialVotingDetected::class, ReputationChanged::class], $world->dispatcher->classes());
        self::assertSame(1, $world->standings->of('ada')->points);
    }

    public function testForgettingAMemberTakesBackWhatTheyGave(): void
    {
        $world = new World();
        $world->recognitions->recognize('helpful', 'bob', 'ada', 'answer:1');
        $world->recognitions->recognize('helpful', 'bob', 'dan', 'answer:3');
        $world->recognitions->recognize('helpful', 'cleo', 'bob', 'answer:2');
        $world->recognitions->correct('ada', 5, 'bob', 'Merged');

        $changes = $world->recognitions->forget('bob');

        self::assertSame([['ada', -10], ['dan', -10]], array_map(static fn (ReputationChange $change): array => [$change->member, $change->delta()], $changes));
        self::assertSame(6, $world->standings->of('ada')->points);
        self::assertSame([], $world->store->entriesOf('bob'));
        self::assertSame([], $world->recognitions->forget('bob'));
    }

    /**
     * Above the cap, points leave the day's count without moving: no event says so, and one that fails must not keep
     * the cache from being told.
     */
    public function testTheStandingsOfThoseAForgottenMemberRecognizedAreReadAgain(): void
    {
        $rules = new ReputationRules([new RecognitionKind('helpful', 10)], startingPoints: 1, floor: 1, dailyCap: 15);
        $world = new World(rules: $rules);

        foreach (['bob', 'cleo'] as $peer) {
            $world->recognitions->recognize('helpful', $peer, 'ada', 'answer:1');
            $world->recognitions->recognize('helpful', $peer, 'dan', 'answer:2');
        }

        self::assertSame([15, 15], [$world->standings->of('ada')->earnedToday, $world->standings->of('dan')->earnedToday]);
        $world->dispatcher->listener = static function (): never {
            throw new LogicException('Down');
        };

        $world->recognitions->forget('bob');
        self::assertSame([10, 10], [$world->standings->of('ada')->earnedToday, $world->standings->of('dan')->earnedToday]);
    }

    public function testACorrectionSentTwiceIsRecordedAndToldOnce(): void
    {
        $world = new World();
        $world->recognitions->correct('ada', 5, 'mod', "Merged\r\ntwice", 'form-1');
        $world->recognitions->correct('ada', 5, 'mod', "Merged\ntwice", 'form-1');

        self::assertSame(6, $world->standings->of('ada')->points);
        self::assertSame([ReputationChanged::class], $world->dispatcher->classes());
    }

    public function testWithoutADispatcherNothingIsTold(): void
    {
        $world = new World();
        $recognitions = new Recognitions($world->reputation->rules(), new InMemoryReputationStore(), $world->clock, new NoMemberLocks(), new NoTransaction(), $world->standings);

        self::assertInstanceOf(ReputationChange::class, $recognitions->recognize('helpful', 'bob', 'ada', 'answer:1'));
        self::assertSame([], $world->dispatcher->events);
    }

    public function testEventsAreHeldWhileTheWorkRuns(): void
    {
        $dispatcher = new Dispatcher();
        $held = new HeldEvents($dispatcher);
        $first = new stdClass();
        $second = new stdClass();
        self::assertSame($first, $held->dispatch($first));
        self::assertSame([$first], $dispatcher->events);

        $held->during(static function () use ($held, $dispatcher, $first, $second): void {
            $held->during(static function () use ($held, $second): void {
                self::assertSame($second, $held->dispatch($second));
            });
            self::assertSame([$first], $dispatcher->events);
        });
        self::assertSame([$first, $second], $dispatcher->events);
        self::assertSame($first, new HeldEvents()->dispatch($first));
    }

    public function testWithoutADispatcherOrALoggerNothingFails(): void
    {
        $event = new stdClass();
        $log = new Log();
        $failing = new Dispatcher(static fn (): never => throw new LogicException('Down'));

        self::assertSame([$event, $event], [new HeldEvents(logger: $log)->dispatch($event), new HeldEvents($failing)->dispatch($event)]);
        self::assertSame([], $log->lines);
    }

    public function testWorkThatFailsTellsNothingAndTheNextTellsItsOwn(): void
    {
        $dispatcher = new Dispatcher();
        $held = new HeldEvents($dispatcher);
        $lost = new stdClass();
        $told = new stdClass();

        try {
            $held->during(static function () use ($held, $lost): never {
                $held->dispatch($lost);

                throw new LogicException('Rolled back');
            });
            self::fail('The error is not hidden.');
        } catch (LogicException) {
            self::assertSame([], $dispatcher->events);
        }

        $held->during(static function () use ($held, $told): void {
            $held->dispatch($told);
        });
        self::assertSame([$told], $dispatcher->events);
    }

    public function testABufferIsReleasedOnce(): void
    {
        $buffer = new EventBuffer();
        $event = new stdClass();
        self::assertSame($event, $buffer->dispatch($event));
        $dispatcher = new Dispatcher();
        $buffer->releaseTo($dispatcher);
        $buffer->releaseTo($dispatcher);
        self::assertSame([$event], $dispatcher->events);
    }
}
