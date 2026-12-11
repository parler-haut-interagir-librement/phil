<?php

declare(strict_types=1);

namespace Phil\Assessment\Tests\Fixtures;

use Phil\Assessment\Definition\Assessment;
use Phil\Assessment\Definition\AssessmentItem;
use Phil\Assessment\Definition\Behaviour;
use Phil\Assessment\Interaction\AnswerPattern;
use Phil\Assessment\Interaction\ChoiceInteraction;
use Phil\Assessment\Interaction\ClozeInteraction;
use Phil\Assessment\Interaction\EssayInteraction;
use Phil\Assessment\Interaction\Gap;
use Phil\Assessment\Interaction\MatchingInteraction;
use Phil\Assessment\Interaction\NumericInteraction;
use Phil\Assessment\Interaction\OrderingInteraction;
use Phil\Assessment\Interaction\ShortAnswerInteraction;
use Phil\Assessment\Interaction\TrueFalseInteraction;
use Phil\Assessment\Question\Choice;
use Phil\Assessment\Question\PartialCredit;
use Phil\Assessment\Question\Question;
use Phil\Assessment\Question\Stimulus;
use Phil\Assessment\Score\Decimal;

/**
 * One question of each type, a stimulus and assessments built on them, for the tests.
 */
final class Samples
{
    private function __construct()
    {
    }

    public static function single(): Question
    {
        return new Question('capital', 1, 'Which city is the capital of France?', new ChoiceInteraction(
            [new Choice('paris', 'Paris'), new Choice('lyon', 'Lyon'), new Choice('nice', 'Nice')],
            ['paris'],
        ), 'Paris has been the capital since 987.', null, ['geography']);
    }

    public static function multiple(PartialCredit $credit = PartialCredit::RightMinusWrong): Question
    {
        return new Question('primes', 1, 'Which numbers are prime?', new ChoiceInteraction(
            [new Choice('a', '2'), new Choice('b', '3'), new Choice('c', '4'), new Choice('d', '5')],
            ['a', 'b', 'd'],
            true,
            $credit,
        ));
    }

    public static function trueFalse(): Question
    {
        return new Question('earth', 1, 'The Earth is round.', new TrueFalseInteraction(true));
    }

    public static function shortAnswer(): Question
    {
        return new Question('author', 1, 'Who wrote Les Misérables?', new ShortAnswerInteraction(
            [new AnswerPattern('Victor Hugo'), new AnswerPattern('*Hugo', 50)],
            false,
            100,
            PartialCredit::PerPart,
        ));
    }

    public static function numeric(): Question
    {
        return new Question('pi', 1, 'Give pi to two decimals.', new NumericInteraction(Decimal::of('3.14'), Decimal::of('0.01')));
    }

    public static function matching(): Question
    {
        return new Question('pairs', 1, 'Match each country to its capital.', new MatchingInteraction(
            [new Choice('fr', 'France'), new Choice('it', 'Italy'), new Choice('es', 'Spain')],
            [new Choice('paris', 'Paris'), new Choice('rome', 'Rome'), new Choice('madrid', 'Madrid'), new Choice('lisbon', 'Lisbon')],
            ['fr' => 'paris', 'it' => 'rome', 'es' => 'madrid'],
            PartialCredit::PerPart,
        ), '', 'passage');
    }

    public static function ordering(): Question
    {
        return new Question('order', 1, 'Put the planets in order from the Sun.', new OrderingInteraction(
            [new Choice('mercury', 'Mercury'), new Choice('venus', 'Venus'), new Choice('earth', 'Earth'), new Choice('mars', 'Mars')],
            PartialCredit::PerPart,
        ), '', 'passage');
    }

    public static function cloze(): Question
    {
        return new Question('cloze', 1, 'Fill the gaps.', new ClozeInteraction(
            'The [[colour]] sky over [[city]].',
            ['colour' => new Gap(['blue', 'azure']), 'city' => new Gap(['Paris'], true)],
            PartialCredit::PerPart,
        ));
    }

    public static function essay(): Question
    {
        return new Question('essay', 1, 'Explain why the sky is blue.', new EssayInteraction(2000, 'Rayleigh scattering is expected.'));
    }

    /**
     * @return list<Question>
     */
    public static function all(): array
    {
        return [self::single(), self::multiple(), self::trueFalse(), self::shortAnswer(), self::numeric(), self::matching(), self::ordering(), self::cloze(), self::essay()];
    }

    public static function stimulus(): Stimulus
    {
        return new Stimulus('passage', 1, 'The solar system', 'The planets go round the Sun.');
    }

    /**
     * @param list<string> $questions
     */
    public static function assessment(Behaviour $behaviour, array $questions = ['capital', 'primes', 'pi', 'essay'], ?int $timeLimit = 600, ?string $passMark = '2'): Assessment
    {
        return new Assessment(
            'quiz',
            'General knowledge',
            array_map(static fn (string $question): AssessmentItem => new AssessmentItem($question, Decimal::of('2')), $questions),
            $behaviour,
            $timeLimit,
            3,
            null === $passMark ? null : Decimal::of($passMark),
        );
    }
}
