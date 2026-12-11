<?php

declare(strict_types=1);

namespace Phil\Assessment\Tests\Unit\Grading;

use DateTimeImmutable;
use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Attempt\AttemptItem;
use Phil\Assessment\Attempt\EndReason;
use Phil\Assessment\Attempt\ManualMark;
use Phil\Assessment\Bank\InMemoryQuestionRepository;
use Phil\Assessment\Definition\Behaviour;
use Phil\Assessment\Definition\Certainty;
use Phil\Assessment\Exception\UnknownQuestion;
use Phil\Assessment\Grading\AttemptResult;
use Phil\Assessment\Grading\Grader;
use Phil\Assessment\Grading\ItemResult;
use Phil\Assessment\Question\Answer;
use Phil\Assessment\Score\Decimal;
use Phil\Assessment\Score\Step;
use Phil\Assessment\Tests\Fixtures\Bank;
use Phil\Assessment\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Grader::class)]
#[CoversClass(AttemptResult::class)]
#[CoversClass(ItemResult::class)]
final class GraderTest extends TestCase
{
    private DateTimeImmutable $now;

    private InMemoryQuestionRepository $bank;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2026-11-24 10:00:00 UTC');
        $this->bank = Bank::filled();
    }

    public function testADeferredAttemptIsMarkedAndExplained(): void
    {
        $attempt = $this->start(Behaviour::deferred())
            ->record(0, Samples::single(), new Answer(['paris']), $this->now)
            ->record(1, Samples::multiple(), new Answer(['a', 'b']), $this->now)
            ->record(2, Samples::numeric(), new Answer('3.2'), $this->now)
            ->end(EndReason::Submitted, $this->now);
        $result = new Grader($this->bank)->grade($attempt);

        self::assertSame('a1', $result->attempt);
        self::assertSame(EndReason::Submitted, $result->endReason);
        self::assertSame(['2', '1.333333', '0', '0'], array_map(static fn (ItemResult $item): ?string => $item->mark?->toString(), $result->items));
        self::assertSame('3.333333', $result->total->toString());
        self::assertSame('8', $result->maximum->toString());
        self::assertFalse($result->pending);
        self::assertTrue($result->passed);
        self::assertEquals([
            new Step('choice.right', ['count' => 2, 'of' => 3]),
            new Step('choice.wrong', ['count' => 0]),
            new Step('partial.right_minus_wrong', ['share' => '2/3']),
            new Step('mark', ['mark' => '1.333333', 'of' => '2']),
        ], $result->items[1]->steps);
        self::assertEquals([new Step('unanswered')], $result->items[3]->steps);
        self::assertFalse($result->items[3]->answered);
        self::assertTrue($result->items[0]->answered);
        self::assertSame(1, $result->items[1]->position);
        self::assertSame('primes', $result->items[1]->question);
        self::assertSame(1, $result->items[1]->version);
        self::assertSame('2', $result->items[1]->maximum->toString());
        self::assertFalse($result->items[1]->isPending());
    }

    public function testAnEssayWaitsForItsMark(): void
    {
        $essay = Samples::essay();
        $attempt = $this->start(Behaviour::deferred())
            ->record(0, Samples::single(), new Answer(['lyon']), $this->now)
            ->record(3, $essay, new Answer('Scattering.'), $this->now)
            ->end(EndReason::Submitted, $this->now);
        $pending = new Grader($this->bank)->grade($attempt);

        self::assertTrue($pending->pending);
        self::assertNull($pending->passed);
        self::assertTrue($pending->items[3]->isPending());
        self::assertEquals([new Step('manual.pending')], $pending->items[3]->steps);
        self::assertSame('0', $pending->total->toString());

        $marked = new Grader($this->bank)->grade($attempt->mark(3, $essay, new ManualMark(Decimal::of('1.5'), 'grace', $this->now)));

        self::assertFalse($marked->pending);
        self::assertSame('1.5', $marked->total->toString());
        self::assertFalse($marked->passed);
        self::assertEquals([new Step('manual.marked', ['mark' => '1.5', 'of' => '2'])], $marked->items[3]->steps);
    }

    public function testThePassMarkIsReachedOrNot(): void
    {
        $exact = $this->start(Behaviour::deferred())->record(0, Samples::single(), new Answer(['paris']), $this->now);

        self::assertTrue(new Grader($this->bank)->grade($exact)->passed);
        self::assertFalse(new Grader($this->bank)->grade($this->start(Behaviour::deferred()))->passed);
        self::assertNull(new Grader($this->bank)->grade(Attempt::start('a2', Samples::assessment(Behaviour::deferred(), passMark: null), $this->bank, 'ada', null, $this->now))->passed);
    }

    public function testCertaintyBasedMarking(): void
    {
        $attempt = $this->start(Behaviour::deferred(true))
            ->record(0, Samples::single(), new Answer(['paris']), $this->now, Certainty::High)
            ->record(1, Samples::multiple(), new Answer(['c']), $this->now, Certainty::Medium)
            ->record(2, Samples::numeric(), new Answer('9'), $this->now, Certainty::Low);
        $result = new Grader($this->bank)->grade($attempt);

        self::assertSame(['6', '-4', '0', '0'], array_map(static fn (ItemResult $item): ?string => $item->mark?->toString(), $result->items));
        self::assertSame('2', $result->total->toString());
        self::assertSame('6', $result->items[0]->maximum->toString());
        self::assertSame('2', $result->items[3]->maximum->toString());
        self::assertSame('20', $result->maximum->toString());
        self::assertEquals([
            new Step('choice.right', ['count' => 1, 'of' => 1]),
            new Step('choice.wrong', ['count' => 0]),
            new Step('certainty', ['level' => 3, 'right' => 3, 'wrong' => -6]),
            new Step('mark', ['mark' => '6', 'of' => '6']),
        ], $result->items[0]->steps);
    }

    public function testCertaintyOnAPartAnswerWeighsBothFactors(): void
    {
        $attempt = $this->start(Behaviour::deferred(true))->record(1, Samples::multiple(), new Answer(['a', 'b']), $this->now, Certainty::High);

        // 2 × (2/3 × 3 + 1/3 × (−6)) = 0.
        self::assertSame('0', new Grader($this->bank)->grade($attempt)->items[1]->mark?->toString());

        $medium = $this->start(Behaviour::deferred(true))->record(1, Samples::multiple(), new Answer(['a', 'b']), $this->now, Certainty::Medium);

        // 2 × (2/3 × 2 + 1/3 × (−2)) = 2 × 2/3, rounded once.
        self::assertSame('1.333333', new Grader($this->bank)->grade($medium)->items[1]->mark?->toString());
    }

    public function testInteractiveTriesCostTheirPenaltyAndTheBestCounts(): void
    {
        $question = Samples::single();
        $attempt = $this->start(Behaviour::interactive(3, Decimal::of('0.25')))
            ->record(0, $question, new Answer(['lyon']), $this->now)
            ->record(0, $question, new Answer(['nice']), $this->now)
            ->record(0, $question, new Answer(['paris']), $this->now);
        $result = new Grader($this->bank)->grade($attempt);

        self::assertSame('1', $result->items[0]->mark?->toString());
        self::assertEquals([
            new Step('choice.right', ['count' => 1, 'of' => 1]),
            new Step('choice.wrong', ['count' => 0]),
            new Step('interactive.try', ['try' => 3, 'penalty' => '1']),
            new Step('mark', ['mark' => '1', 'of' => '2']),
        ], $result->items[0]->steps);
    }

    public function testThePenaltyNeverTakesAMarkBelowZero(): void
    {
        $multiple = Samples::multiple();
        $attempt = $this->start(Behaviour::interactive(3, Decimal::of('0.5')))
            ->record(1, $multiple, new Answer(['a', 'b']), $this->now)
            ->record(1, $multiple, new Answer(['c']), $this->now)
            ->record(1, $multiple, new Answer(['a', 'b', 'd']), $this->now);
        $result = new Grader($this->bank)->grade($attempt);

        // First try: 2 × 2/3 = 1.333333; third: 2 − 2 × 0.5 × 2 = 0.
        self::assertSame('1.333333', $result->items[1]->mark?->toString());
        self::assertEquals(new Step('interactive.try', ['try' => 1, 'penalty' => '0']), $result->items[1]->steps[3]);

        $wrong = $this->start(Behaviour::interactive(2, Decimal::fromInt(1)))
            ->record(0, Samples::single(), new Answer(['lyon']), $this->now)
            ->record(0, Samples::single(), new Answer(['paris']), $this->now);

        self::assertSame('0', new Grader($this->bank)->grade($wrong)->items[0]->mark?->toString());
        self::assertEquals(new Step('interactive.try', ['try' => 1, 'penalty' => '0']), new Grader($this->bank)->grade($wrong)->items[0]->steps[2]);
    }

    public function testAnInteractiveTieKeepsTheFirstTry(): void
    {
        $attempt = $this->start(Behaviour::interactive(2))
            ->record(0, Samples::single(), new Answer(['lyon']), $this->now)
            ->record(0, Samples::single(), new Answer(['nice']), $this->now);

        self::assertEquals(new Step('interactive.try', ['try' => 1, 'penalty' => '0']), new Grader($this->bank)->grade($attempt)->items[0]->steps[2]);
    }

    public function testAnInteractiveEssayWaitsForAPerson(): void
    {
        $attempt = $this->start(Behaviour::interactive(2))->record(3, Samples::essay(), new Answer('Text'), $this->now);

        self::assertTrue(new Grader($this->bank)->grade($attempt)->items[3]->isPending());
    }

    public function testTheCreditOfTheLastAnswer(): void
    {
        $attempt = $this->start(Behaviour::interactive(2))->record(0, Samples::single(), new Answer(['paris']), $this->now);
        $grader = new Grader($this->bank);

        self::assertTrue($grader->credit($attempt->items[0], Samples::single())?->isFull());
        self::assertNull($grader->credit($attempt->items[1], Samples::multiple()));
    }

    public function testALostVersionIsSaid(): void
    {
        $attempt = new Attempt('a1', 'quiz', 'ada', $this->now, null, Behaviour::deferred(), 1, [new AttemptItem('capital', 9, Decimal::fromInt(1))]);

        $this->expectExceptionObject(UnknownQuestion::named('capital', 9));

        new Grader($this->bank)->grade($attempt);
    }

    private function start(Behaviour $behaviour): Attempt
    {
        return Attempt::start('a1', Samples::assessment($behaviour, passMark: '2'), $this->bank, 'ada', null, $this->now);
    }
}
