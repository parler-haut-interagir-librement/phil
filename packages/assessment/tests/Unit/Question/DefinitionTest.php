<?php

declare(strict_types=1);

namespace Phil\Assessment\Tests\Unit\Question;

use Phil\Assessment\Definition\Accommodation;
use Phil\Assessment\Definition\Assessment;
use Phil\Assessment\Definition\AssessmentItem;
use Phil\Assessment\Definition\Behaviour;
use Phil\Assessment\Definition\BehaviourMode;
use Phil\Assessment\Definition\Certainty;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Interaction\TrueFalseInteraction;
use Phil\Assessment\Question\Identifier;
use Phil\Assessment\Question\Question;
use Phil\Assessment\Question\QuestionType;
use Phil\Assessment\Question\Stimulus;
use Phil\Assessment\Score\Decimal;
use Phil\Assessment\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Question::class)]
#[CoversClass(Stimulus::class)]
#[CoversClass(Identifier::class)]
#[CoversClass(InvalidQuestion::class)]
#[CoversClass(Assessment::class)]
#[CoversClass(AssessmentItem::class)]
#[CoversClass(Behaviour::class)]
#[CoversClass(Certainty::class)]
#[CoversClass(Accommodation::class)]
final class DefinitionTest extends TestCase
{
    public function testAQuestionKeepsItsVersionAndItsParts(): void
    {
        $question = Samples::single();
        $next = $question->withVersion(2);

        self::assertSame(QuestionType::SingleChoice, $question->type());
        self::assertSame(2, $next->version);
        self::assertSame(1, $question->version);
        self::assertSame($question->stem, $next->stem);
        self::assertSame($question->interaction, $next->interaction);
        self::assertSame('Paris has been the capital since 987.', $next->feedback);
        self::assertSame(['geography'], $next->tags);
        self::assertSame('passage', Samples::matching()->withVersion(3)->stimulus);
    }

    public function testTheRulesOfAQuestion(): void
    {
        $interaction = new TrueFalseInteraction(true);

        foreach ([
            'The question identifier must be 1 to 64 lower-case letters, digits, "_", "." or "-", starting with a letter or a digit.' => static fn (): Question => new Question('Capital', 1, 'Stem', $interaction),
            'A version is a whole number from 1.' => static fn (): Question => new Question('q', 0, 'Stem', $interaction),
            'The stem of a question must be non-empty and 10000 characters at most.' => static fn (): Question => new Question('q', 1, ' ', $interaction),
            'The feedback of a question must be 10000 characters at most.' => static fn (): Question => new Question('q', 1, 'Stem', $interaction, str_repeat('a', 10_001)),
            'The stimulus identifier must be 1 to 64 lower-case letters, digits, "_", "." or "-", starting with a letter or a digit.' => static fn (): Question => new Question('q', 1, 'Stem', $interaction, '', '-x'),
            'A question has 20 distinct tags at most.' => static fn (): Question => new Question('q', 1, 'Stem', $interaction, '', null, ['a', 'a']),
            'The tag identifier must be 1 to 64 lower-case letters, digits, "_", "." or "-", starting with a letter or a digit.' => static fn (): Question => new Question('q', 1, 'Stem', $interaction, '', null, ['A']),
            'The stem of a question is not UTF-8.' => static fn (): Question => new Question('q', 1, "\xff", $interaction),
        ] as $message => $build) {
            try {
                $build();
                self::fail($message);
            } catch (InvalidQuestion $invalidQuestion) {
                self::assertSame($message, $invalidQuestion->getMessage());
            }
        }

        self::assertCount(20, new Question('q', 1, str_repeat('a', 10_000), $interaction, str_repeat('a', 10_000), null, array_map(static fn (int $index): string => 't'.$index, range(1, 20)))->tags);
        self::assertSame(str_repeat('a', 64), Identifier::assert(str_repeat('a', 64), 'question'));
        self::assertSame('0.a_b-c', Identifier::assert('0.a_b-c', 'question'));

        $this->expectException(InvalidQuestion::class);

        new Question('q', 1, 'Stem', $interaction, '', null, array_map(static fn (int $index): string => 't'.$index, range(1, 21)));
    }

    public function testAnIdentifierHasSixtyFourCharactersAtMost(): void
    {
        $this->expectException(InvalidQuestion::class);

        Identifier::assert(str_repeat('a', 65), 'question');
    }

    public function testAStimulusIsVersioned(): void
    {
        $stimulus = Samples::stimulus();

        self::assertSame(2, $stimulus->withVersion(2)->version);
        self::assertSame('The solar system', $stimulus->withVersion(2)->title);
        self::assertSame('The planets go round the Sun.', $stimulus->withVersion(2)->text);
        self::assertSame('', new Stimulus('s', 1, '', 'Text')->title);

        foreach ([
            'The stimulus identifier must be 1 to 64 lower-case letters, digits, "_", "." or "-", starting with a letter or a digit.' => static fn (): Stimulus => new Stimulus('S', 1, '', 'Text'),
            'A version is a whole number from 1.' => static fn (): Stimulus => new Stimulus('s', 0, '', 'Text'),
            'The title of a stimulus must be 200 characters at most.' => static fn (): Stimulus => new Stimulus('s', 1, str_repeat('t', 201), 'Text'),
            'The assessment identifier must be 1 to 64 lower-case letters, digits, "_", "." or "-", starting with a letter or a digit.' => static fn (): Assessment => new Assessment('A', 'A', [new AssessmentItem('q', Decimal::fromInt(1))], Behaviour::deferred()),
            'The question identifier must be 1 to 64 lower-case letters, digits, "_", "." or "-", starting with a letter or a digit.' => static fn (): AssessmentItem => new AssessmentItem('Q', Decimal::fromInt(1)),
        ] as $message => $build) {
            try {
                $build();
                self::fail($message);
            } catch (InvalidQuestion $invalidQuestion) {
                self::assertSame($message, $invalidQuestion->getMessage());
            }
        }

        self::assertSame(str_repeat('é', 200), new Stimulus('s', 1, str_repeat('é', 200), 'Text')->title, 'a length counts characters');

        $this->expectExceptionMessageIsOrContains('The text of a stimulus must be non-empty and 50000 characters at most.');

        new Stimulus('s', 1, 'Title', '');
    }

    public function testTheBehaviours(): void
    {
        $deferred = Behaviour::deferred();
        $certainty = Behaviour::deferred(true);
        $interactive = Behaviour::interactive(3, Decimal::of('0.25'));

        self::assertSame(BehaviourMode::Deferred, $deferred->mode);
        self::assertFalse($deferred->isInteractive());
        self::assertSame(1, $deferred->triesFor(new Accommodation('ada', 0, 5)));
        self::assertSame(1, $deferred->maxTries);
        self::assertSame(1, Behaviour::interactive(1)->maxTries);
        self::assertSame(1, $deferred->maximumFactor());
        self::assertSame(3, $certainty->maximumFactor());
        self::assertTrue($certainty->certainty);
        self::assertTrue($interactive->isInteractive());
        self::assertFalse($interactive->certainty);
        self::assertSame(3, $interactive->triesFor(null));
        self::assertSame(5, $interactive->triesFor(new Accommodation('ada', 0, 2)));
        self::assertSame('0.25', $interactive->penalty->toString());
        self::assertSame('0', Behaviour::interactive()->penalty->toString());
        self::assertSame(3, Behaviour::interactive()->maxTries);
        self::assertSame(10, Behaviour::interactive(10, Decimal::fromInt(1))->maxTries);

        foreach ([[0, '0'], [11, '0'], [3, '-0.1'], [3, '1.000001']] as [$tries, $penalty]) {
            try {
                Behaviour::interactive($tries, Decimal::of($penalty));
                self::fail('Refused behaviour.');
            } catch (InvalidQuestion $invalidQuestion) {
                self::assertContains($invalidQuestion->getMessage(), ['An interactive assessment allows 1 to 10 tries per question.', 'The penalty of a try is a share of the points from 0 to 1.']);
            }
        }
    }

    public function testTheFactorsOfCertainty(): void
    {
        self::assertSame([1, 2, 3], array_map(static fn (Certainty $certainty): int => $certainty->rightFactor(), Certainty::cases()));
        self::assertSame([0, -2, -6], array_map(static fn (Certainty $certainty): int => $certainty->wrongFactor(), Certainty::cases()));
    }

    public function testTheRulesOfAnAccommodation(): void
    {
        $accommodation = new Accommodation(str_repeat('a', 191), 86_400, 10);
        $none = new Accommodation('ada');

        self::assertSame([0, 0], [$none->extraSeconds, $none->extraTries]);

        self::assertSame(86_400, $accommodation->extraSeconds);
        self::assertSame(10, $accommodation->extraTries);

        foreach ([['', 0, 0], [str_repeat('a', 192), 0, 0], ["\xff", 0, 0], ['a', -1, 0], ['a', 86_401, 0], ['a', 0, -1], ['a', 0, 11]] as [$person, $seconds, $tries]) {
            try {
                new Accommodation($person, $seconds, $tries);
                self::fail('Refused accommodation.');
            } catch (InvalidQuestion) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testAnAssessmentAndItsHighestMark(): void
    {
        $assessment = Samples::assessment(Behaviour::deferred());

        self::assertSame('8', $assessment->maximum()->toString());
        self::assertSame('24', Samples::assessment(Behaviour::deferred(true), passMark: '24')->maximum()->toString());
        self::assertSame(86_400, Samples::assessment(Behaviour::deferred(), timeLimit: 86_400)->timeLimit);
        self::assertSame(60, Samples::assessment(Behaviour::deferred(), timeLimit: 60)->timeLimit);
        self::assertNull(Samples::assessment(Behaviour::deferred(), timeLimit: null, passMark: null)->passMark);
        self::assertSame('0', Samples::assessment(Behaviour::deferred(), passMark: '0')->passMark?->toString());
        self::assertSame('8', Samples::assessment(Behaviour::deferred(), passMark: '8')->passMark?->toString());
    }

    public function testTheRulesOfAnAssessment(): void
    {
        $item = new AssessmentItem('q', Decimal::fromInt(1));
        $behaviour = Behaviour::deferred();

        foreach ([
            'An assessment has 1 to 500 questions.' => static fn (): Assessment => new Assessment('a', 'A', [], $behaviour),
            'An assessment holds a question once.' => static fn (): Assessment => new Assessment('a', 'A', [$item, $item], $behaviour),
            'The time limit of an assessment is 60 to 86,400 seconds.' => static fn (): Assessment => new Assessment('a', 'A', [$item], $behaviour, 59),
            'An assessment allows 1 to 100 attempts per person.' => static fn (): Assessment => new Assessment('a', 'A', [$item], $behaviour, null, 0),
            'The pass mark of an assessment is from 0 to its highest mark.' => static fn (): Assessment => new Assessment('a', 'A', [$item], $behaviour, null, null, Decimal::of('1.000001')),
            'A question of an assessment is worth more than 0 and at most 10,000 points.' => static fn (): AssessmentItem => new AssessmentItem('q', Decimal::zero()),
            'The title of an assessment must be non-empty and 200 characters at most.' => static fn (): Assessment => new Assessment('a', '', [$item], $behaviour),
        ] as $message => $build) {
            try {
                $build();
                self::fail($message);
            } catch (InvalidQuestion $invalidQuestion) {
                self::assertSame($message, $invalidQuestion->getMessage());
            }
        }

        foreach ([static fn (): Assessment => new Assessment('a', 'A', [$item], $behaviour, 86_401), static fn (): Assessment => new Assessment('a', 'A', [$item], $behaviour, null, 101), static fn (): Assessment => new Assessment('a', 'A', [$item], $behaviour, null, null, Decimal::of('-0.1')), static fn (): AssessmentItem => new AssessmentItem('q', Decimal::of('10000.000001'))] as $build) {
            try {
                $build();
                self::fail('Refused.');
            } catch (InvalidQuestion) {
                self::addToAssertionCount(1);
            }
        }

        self::assertSame(100, new Assessment('a', 'A', [$item], $behaviour, null, 100)->maxAttempts);
        self::assertSame(1, new Assessment('a', 'A', [$item], $behaviour, null, 1)->maxAttempts);
        self::assertSame('10000', new AssessmentItem('q', Decimal::fromInt(10_000))->points->toString());
        self::assertCount(500, new Assessment('a', 'A', array_map(static fn (int $index): AssessmentItem => new AssessmentItem('q'.$index, Decimal::fromInt(1)), range(1, 500)), $behaviour)->items);

        $this->expectException(InvalidQuestion::class);

        new Assessment('a', 'A', array_map(static fn (int $index): AssessmentItem => new AssessmentItem('q'.$index, Decimal::fromInt(1)), range(1, 501)), $behaviour);
    }
}
