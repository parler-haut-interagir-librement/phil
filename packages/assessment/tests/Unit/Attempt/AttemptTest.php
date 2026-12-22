<?php

declare(strict_types=1);

namespace Phil\Assessment\Tests\Unit\Attempt;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Attempt\AttemptItem;
use Phil\Assessment\Attempt\EndReason;
use Phil\Assessment\Attempt\ItemTry;
use Phil\Assessment\Attempt\ManualMark;
use Phil\Assessment\Bank\InMemoryQuestionRepository;
use Phil\Assessment\Definition\Accommodation;
use Phil\Assessment\Definition\Behaviour;
use Phil\Assessment\Definition\Certainty;
use Phil\Assessment\Exception\AttemptRefused;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Exception\UnknownQuestion;
use Phil\Assessment\Format\AttemptFormat;
use Phil\Assessment\Interaction\ChoiceInteraction;
use Phil\Assessment\Question\Answer;
use Phil\Assessment\Question\Choice;
use Phil\Assessment\Question\Question;
use Phil\Assessment\Score\Decimal;
use Phil\Assessment\Tests\Fixtures\Bank;
use Phil\Assessment\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Attempt::class)]
#[CoversClass(AttemptItem::class)]
#[CoversClass(ItemTry::class)]
#[CoversClass(ManualMark::class)]
#[CoversClass(EndReason::class)]
#[CoversClass(AttemptRefused::class)]
final class AttemptTest extends TestCase
{
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2026-11-24 10:00:00 UTC');
    }

    public function testAnAttemptKeepsTheVersionsItStartedWith(): void
    {
        $bank = Bank::filled();
        $bank->add(Samples::single()->withVersion(2));

        $attempt = Attempt::start('a1', Samples::assessment(Behaviour::deferred(), ['capital', 'pairs']), $bank, 'ada', new Accommodation('ada', 120), $this->now);

        self::assertSame('a1', $attempt->id);
        self::assertSame('quiz', $attempt->assessment);
        self::assertSame('ada', $attempt->person);
        self::assertSame($this->now, $attempt->startedAt);
        self::assertSame('2026-11-24 10:12:00', $attempt->deadline?->format('Y-m-d H:i:s'));
        self::assertSame(2, $attempt->items[0]->version);
        self::assertSame('2', $attempt->items[0]->points->toString());
        self::assertNull($attempt->items[0]->stimulus);
        self::assertSame('passage', $attempt->items[1]->stimulus);
        self::assertSame(1, $attempt->items[1]->stimulusVersion);
        self::assertSame(1, $attempt->triesAllowed);
        self::assertSame('2', $attempt->passMark?->toString());
        self::assertFalse($attempt->isEnded());
        self::assertSame(720, $attempt->secondsLeft($this->now));
        self::assertSame(0, $attempt->secondsLeft($this->now->modify('+1 hour')));
    }

    public function testAnAttemptWithoutTimeLimitHasNoDeadline(): void
    {
        $attempt = Attempt::start('a1', Samples::assessment(Behaviour::interactive(2), timeLimit: null), Bank::filled(), 'ada', new Accommodation('ada', 120, 1), $this->now);

        self::assertNull($attempt->deadline);
        self::assertNull($attempt->secondsLeft($this->now));
        self::assertFalse($attempt->isPastDeadline($this->now->modify('+10 days')));
        self::assertSame(3, $attempt->triesAllowed);
        self::assertSame($attempt, $attempt->expireIfDue($this->now->modify('+10 days')));
    }

    public function testAnAttemptNeedsEveryQuestionAndStimulusOfTheBank(): void
    {
        try {
            Attempt::start('a1', Samples::assessment(Behaviour::deferred(), ['missing']), Bank::filled(), 'ada', null, $this->now);
            self::fail('A question is missing.');
        } catch (UnknownQuestion $unknownQuestion) {
            self::assertSame('The bank holds no question "missing".', $unknownQuestion->getMessage());
        }

        $bank = new InMemoryQuestionRepository();
        $bank->add(Samples::matching());

        $this->expectExceptionObject(UnknownQuestion::stimulus('passage'));

        Attempt::start('a1', Samples::assessment(Behaviour::deferred(), ['pairs']), $bank, 'ada', null, $this->now);
    }

    public function testDeferredAnswersReplaceEachOther(): void
    {
        $question = Samples::single();
        $attempt = $this->start(Behaviour::deferred())
            ->record(0, $question, new Answer(['lyon']), $this->now)
            ->record(0, $question, new Answer(['paris']), $this->now->modify('+1 minute'));

        self::assertCount(1, $attempt->items[0]->tries);
        self::assertSame(['paris'], $attempt->items[0]->lastTry()?->answer->value);
        self::assertSame('2026-11-24 10:01:00', $attempt->items[0]->lastTry()->at->format('Y-m-d H:i:s'));
        self::assertNull($attempt->items[1]->lastTry());
        self::assertSame(1, $attempt->triesLeft(1, Samples::multiple()));
        self::assertSame(0, $attempt->triesLeft(0, $question));
    }

    public function testInteractiveTriesStopAtTheLimitOrAtAFullCredit(): void
    {
        $question = Samples::single();
        $attempt = $this->start(Behaviour::interactive(3));

        self::assertSame(3, $attempt->triesLeft(0, $question));

        $attempt = $attempt->record(0, $question, new Answer(['lyon']), $this->now);
        self::assertSame(2, $attempt->triesLeft(0, $question));

        $attempt = $attempt->record(0, $question, new Answer(['paris']), $this->now);
        self::assertCount(2, $attempt->items[0]->tries);
        self::assertSame(0, $attempt->triesLeft(0, $question));

        $this->expectExceptionObject(AttemptRefused::because(AttemptRefused::NO_TRIES_LEFT));

        $attempt->record(0, $question, new Answer(['paris']), $this->now);
    }

    public function testInteractiveTriesStopAtTheLimit(): void
    {
        $question = Samples::single();
        $attempt = $this->start(Behaviour::interactive(2))
            ->record(0, $question, new Answer(['lyon']), $this->now)
            ->record(0, $question, new Answer(['nice']), $this->now);

        self::assertSame(0, $attempt->triesLeft(0, $question));

        try {
            $attempt->record(0, $question, new Answer(['paris']), $this->now);
            self::fail('No try left.');
        } catch (AttemptRefused $attemptRefused) {
            self::assertSame(AttemptRefused::NO_TRIES_LEFT, $attemptRefused->reason);
            self::assertSame('The attempt refuses the operation: attempt.no_tries_left.', $attemptRefused->getMessage());
        }
    }

    public function testCertaintyIsAskedOnlyWhenTheAssessmentUsesIt(): void
    {
        $question = Samples::single();
        $attempt = $this->start(Behaviour::deferred(true));

        self::assertSame(Certainty::High, $attempt->record(0, $question, new Answer(['paris']), $this->now, Certainty::High)->items[0]->lastTry()?->certainty);
        self::assertNull($attempt->record(3, Samples::essay(), new Answer('Text'), $this->now)->items[3]->lastTry()?->certainty);

        try {
            $attempt->record(0, $question, new Answer(['paris']), $this->now);
            self::fail('The certainty is required.');
        } catch (AttemptRefused $attemptRefused) {
            self::assertSame(AttemptRefused::CERTAINTY_REQUIRED, $attemptRefused->reason);
        }

        try {
            $attempt->record(3, Samples::essay(), new Answer('Text'), $this->now, Certainty::Low);
            self::fail('An essay takes no certainty.');
        } catch (AttemptRefused $attemptRefused) {
            self::assertSame(AttemptRefused::CERTAINTY_NOT_USED, $attemptRefused->reason);
        }

        $this->expectExceptionObject(AttemptRefused::because(AttemptRefused::CERTAINTY_NOT_USED));

        $this->start(Behaviour::deferred())->record(0, $question, new Answer(['paris']), $this->now, Certainty::Low);
    }

    public function testAnAnswerNamesAQuestionOfTheAttempt(): void
    {
        $attempt = $this->start(Behaviour::deferred());

        foreach ([[9, Samples::single()], [0, Samples::multiple()], [0, Samples::single()->withVersion(2)]] as [$position, $question]) {
            try {
                $attempt->record($position, $question, new Answer(['a']), $this->now);
                self::fail('Not a question of the attempt.');
            } catch (AttemptRefused $attemptRefused) {
                self::assertSame(AttemptRefused::UNKNOWN_ITEM, $attemptRefused->reason);
            }
        }
    }

    public function testAStoredAttemptWithMoreTriesThanAllowedHasNoneLeft(): void
    {
        $data = AttemptFormat::toArray($this->start(Behaviour::deferred())->record(0, Samples::single(), new Answer(['paris']), $this->now));
        self::assertIsArray($data['items']);
        self::assertIsArray($data['items'][0]);
        self::assertIsArray($data['items'][0]['tries']);
        $data['items'][0]['tries'][] = $data['items'][0]['tries'][0];

        self::assertSame(0, AttemptFormat::fromArray($data)->triesLeft(0, Samples::single()));
    }

    public function testTheDeadlineIsTheServersWithItsGrace(): void
    {
        $attempt = $this->start(Behaviour::deferred());
        $deadline = $this->now->modify('+600 seconds');

        self::assertFalse($attempt->isPastDeadline($deadline));
        self::assertTrue($attempt->isPastDeadline($deadline->modify('+1 second')));
        self::assertFalse($attempt->isPastDeadline($deadline->modify('+5 seconds'), 5));
        self::assertTrue($attempt->isPastDeadline($deadline->modify('+6 seconds'), 5));
        self::assertCount(1, $attempt->record(0, Samples::single(), new Answer(['paris']), $deadline->modify('+5 seconds'), null, 5)->items[0]->tries);

        self::assertCount(1, $attempt->record(0, Samples::single(), new Answer(['paris']), $deadline)->items[0]->tries, 'without grace, the deadline itself still records');
        self::assertSame(EndReason::Submitted, $attempt->end(EndReason::Submitted, $deadline)->endReason);
        self::assertSame(EndReason::TimeExpired, $attempt->end(EndReason::Submitted, $deadline->modify('+1 second'))->endReason);
        self::assertSame($attempt, $attempt->expireIfDue($deadline));
        self::assertSame(EndReason::TimeExpired, $attempt->expireIfDue($deadline->modify('+1 second'))->endReason);

        $this->expectExceptionObject(AttemptRefused::because(AttemptRefused::EXPIRED));

        $attempt->record(0, Samples::single(), new Answer(['paris']), $deadline->modify('+1 second'));
    }

    public function testAnAttemptEndsOnceWithItsReason(): void
    {
        $attempt = $this->start(Behaviour::deferred());
        $ended = $attempt->end(EndReason::Submitted, $this->now->modify('+5 minutes'));

        self::assertTrue($ended->isEnded());
        self::assertSame(EndReason::Submitted, $ended->endReason);
        self::assertSame('2026-11-24 10:05:00', $ended->endedAt?->format('Y-m-d H:i:s'));
        self::assertSame(EndReason::AdaptiveStop, $attempt->end(EndReason::AdaptiveStop, $this->now)->endReason);
        self::assertSame(EndReason::Submitted, $attempt->end(EndReason::Submitted, $this->now->modify('+605 seconds'), 5)->endReason);
        self::assertSame($ended, $ended->expireIfDue($this->now->modify('+1 day')));

        try {
            $ended->record(0, Samples::single(), new Answer(['paris']), $this->now);
            self::fail('An ended attempt records nothing.');
        } catch (AttemptRefused $attemptRefused) {
            self::assertSame(AttemptRefused::ENDED, $attemptRefused->reason);
        }

        $this->expectExceptionObject(AttemptRefused::because(AttemptRefused::ENDED));

        $ended->end(EndReason::Submitted, $this->now);
    }

    public function testAnAttemptPastItsDeadlineEndsAtIt(): void
    {
        $attempt = $this->start(Behaviour::deferred());
        $late = $this->now->modify('+700 seconds');

        $sent = $attempt->end(EndReason::Submitted, $late);
        self::assertSame(EndReason::TimeExpired, $sent->endReason);
        self::assertSame('2026-11-24 10:10:00', $sent->endedAt?->format('Y-m-d H:i:s'));

        $expired = $attempt->expireIfDue($late);
        self::assertSame(EndReason::TimeExpired, $expired->endReason);
        self::assertSame('2026-11-24 10:10:00', $expired->endedAt?->format('Y-m-d H:i:s'));
        self::assertSame($attempt, $attempt->expireIfDue($this->now->modify('+600 seconds')));
        self::assertSame($attempt, $attempt->expireIfDue($late, 100));
    }

    public function testAnAnswerMarkedByHandOnceTheAttemptEnded(): void
    {
        $essay = Samples::essay();
        $attempt = $this->start(Behaviour::deferred())->record(3, $essay, new Answer('Scattering.'), $this->now);
        $mark = new ManualMark(Decimal::of('1.5'), 'grace', $this->now, 'Good.');

        try {
            $attempt->mark(3, $essay, $mark);
            self::fail('The attempt is open.');
        } catch (AttemptRefused $attemptRefused) {
            self::assertSame(AttemptRefused::NOT_ENDED, $attemptRefused->reason);
        }

        $ended = $attempt->end(EndReason::Submitted, $this->now);
        $marked = $ended->mark(3, $essay, $mark);

        self::assertSame($mark, $marked->items[3]->manual);
        self::assertSame(['Scattering.'], [$marked->items[3]->lastTry()?->answer->value]);
        self::assertSame('2', $ended->mark(3, $essay, new ManualMark(Decimal::of('2'), 'grace', $this->now))->items[3]->manual?->mark->toString());
        self::assertSame('0', $ended->mark(3, $essay, new ManualMark(Decimal::zero(), 'grace', $this->now))->items[3]->manual?->mark->toString());

        foreach ([[0, Samples::single(), '1', AttemptRefused::NOT_MANUAL], [3, $essay->withVersion(2), '1', AttemptRefused::NOT_MANUAL], [3, $essay, '2.000001', AttemptRefused::MARK_OUT_OF_RANGE], [3, $essay, '-0.5', AttemptRefused::MARK_OUT_OF_RANGE], [3, new Question('other', 1, 'Stem', $essay->interaction), '1', AttemptRefused::NOT_MANUAL]] as [$position, $question, $value, $reason]) {
            try {
                $ended->mark($position, $question, new ManualMark(Decimal::of($value), 'grace', $this->now));
                self::fail($reason);
            } catch (AttemptRefused $attemptRefused) {
                self::assertSame($reason, $attemptRefused->reason);
            }
        }
    }

    public function testEachQuestionOfAnAttemptHasItsOwnSeed(): void
    {
        $item = new AttemptItem('capital', 1, Decimal::fromInt(1));
        $attempt = new Attempt('a1', 'quiz', 'ada', new DateTimeImmutable(), null, Behaviour::deferred(), 1, [$item]);
        $twin = new ChoiceInteraction([new Choice('a', 'A'), new Choice('b', 'B'), new Choice('c', 'C'), new Choice('d', 'D'), new Choice('e', 'E')], ['a'], draw: 2);
        $differ = false;

        self::assertSame("a1\0capital", $attempt->seedFor('capital'));

        // Two questions whose choices share identifiers draw apart in some attempt at least.
        foreach (range(1, 20) as $number) {
            $other = new Attempt('a'.$number, 'quiz', 'ada', new DateTimeImmutable(), null, Behaviour::deferred(), 1, [$item]);
            $differ = $differ || $twin->shown($other->seedFor('first')) !== $twin->shown($other->seedFor('second'));
        }

        self::assertTrue($differ);
    }

    public function testTheRulesOfAnAttempt(): void
    {
        $item = new AttemptItem('capital', 1, Decimal::fromInt(1));
        $behaviour = Behaviour::deferred();

        foreach ([
            static fn (): Attempt => new Attempt('', 'quiz', 'ada', new DateTimeImmutable(), null, $behaviour, 1, [$item]),
            static fn (): Attempt => new Attempt(str_repeat('a', 65), 'quiz', 'ada', new DateTimeImmutable(), null, $behaviour, 1, [$item]),
            static fn (): Attempt => new Attempt('a', 'quiz', '', new DateTimeImmutable(), null, $behaviour, 1, [$item]),
            static fn (): Attempt => new Attempt('a', 'quiz', str_repeat('a', 192), new DateTimeImmutable(), null, $behaviour, 1, [$item]),
            static fn (): Attempt => new Attempt('a', 'quiz', 'ada', new DateTimeImmutable(), null, $behaviour, 1, []),
            static fn (): Attempt => new Attempt('a', 'quiz', 'ada', new DateTimeImmutable(), null, $behaviour, 0, [$item]),
            static fn (): Attempt => new Attempt('a', 'quiz', 'ada', new DateTimeImmutable(), null, $behaviour, 1, [$item], null, new DateTimeImmutable()),
            static fn (): Attempt => new Attempt('a', 'quiz', 'ada', new DateTimeImmutable(), null, $behaviour, 1, [$item], null, null, EndReason::Submitted),
            static fn (): ManualMark => new ManualMark(Decimal::zero(), '', new DateTimeImmutable()),
            static fn (): ManualMark => new ManualMark(Decimal::zero(), str_repeat('a', 192), new DateTimeImmutable()),
            static fn (): ManualMark => new ManualMark(Decimal::zero(), 'a', new DateTimeImmutable(), str_repeat('a', 10_001)),
        ] as $index => $build) {
            try {
                $build();
                self::fail('Refused '.$index);
            } catch (InvalidQuestion) {
                self::addToAssertionCount(1);
            }
        }

        self::assertSame(str_repeat('a', 64), new Attempt(str_repeat('a', 64), 'quiz', str_repeat('a', 191), new DateTimeImmutable(), null, $behaviour, 1, [$item])->id);
        self::assertSame(str_repeat('a', 191), new ManualMark(Decimal::zero(), str_repeat('a', 191), new DateTimeImmutable(), str_repeat('a', 10_000))->marker);

        $this->expectExceptionObject(AttemptRefused::because(AttemptRefused::UNKNOWN_ITEM));

        new Attempt('a', 'quiz', 'ada', new DateTimeImmutable(), null, $behaviour, 1, [$item])->item(1);
    }

    private function start(Behaviour $behaviour): Attempt
    {
        return Attempt::start('a1', Samples::assessment($behaviour), Bank::filled(), 'ada', null, $this->now);
    }

    public function testTheTimeLimitAndTheGraceLastTheirLengthWhenTheClocksGoBack(): void
    {
        $now = new DateTimeImmutable('2026-11-01T01:45:00-04:00')->setTimezone(new DateTimeZone('America/Toronto'));
        $attempt = Attempt::start('a1', Samples::assessment(Behaviour::interactive(2), timeLimit: 1_800), Bank::filled(), 'ada', null, $now);

        self::assertSame(1_800, $attempt->secondsLeft($now));

        $earlier = Attempt::start('a2', Samples::assessment(Behaviour::interactive(2), timeLimit: 1_800), Bank::filled(), 'ada', null, $now->setTimestamp($now->getTimestamp() - 3_600));
        $end = $now->setTimestamp($now->getTimestamp() - 1_800);

        self::assertFalse($earlier->isPastDeadline($end->setTimestamp($end->getTimestamp() + 3_600), 3_600));
        self::assertTrue($earlier->isPastDeadline($end->setTimestamp($end->getTimestamp() + 3_601), 3_600));
    }
}
