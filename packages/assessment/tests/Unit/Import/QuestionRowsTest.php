<?php

declare(strict_types=1);

namespace Phil\Assessment\Tests\Unit\Import;

use Phil\Assessment\Exception\InvalidRow;
use Phil\Assessment\Import\QuestionRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(QuestionRows::class)]
final class QuestionRowsTest extends TestCase
{
    public function testARowIsTheFirstVersionOfItsQuestion(): void
    {
        self::assertSame(1, QuestionRows::question(['question_id' => 'q', 'type' => 'true_false', 'stem' => 'S', 'correct' => 'true'])->version);
    }

    public function testTheChoicesAreNumberedInTheirOrderSkippingTheEmptyOnes(): void
    {
        $question = QuestionRows::question(['question_id' => 'q', 'type' => 'single_choice', 'stem' => 'S', 'choices' => ' | A | |B', 'correct' => '2']);

        self::assertSame([['id' => '1', 'text' => 'A'], ['id' => '2', 'text' => 'B']], $question->interaction->toArray()['choices']);
        self::assertSame(['2'], $question->interaction->toArray()['correct']);
    }

    public function testASingleChoiceReadsItsDraw(): void
    {
        $row = ['question_id' => 'q', 'type' => 'single_choice', 'stem' => 'S', 'choices' => 'A|B|C|D', 'correct' => '1', 'draw' => 3];

        self::assertSame(3, QuestionRows::question($row)->interaction->toArray()['draw']);
        self::assertSame(2, QuestionRows::question([...$row, 'draw' => 2])->interaction->toArray()['draw']);
        self::assertArrayNotHasKey('draw', QuestionRows::question([...$row, 'draw' => null])->interaction->toArray());
        $this->assertRefused([...$row, 'draw' => 1], 'draw', 'Only a single choice draws its choices, two at least.');
        $this->assertRefused([...$row, 'type' => 'multiple_choice'], 'draw', 'Only a single choice draws its choices, two at least.');
    }

    public function testANumericQuestionReadsItsUnit(): void
    {
        $row = ['question_id' => 'q', 'type' => 'numeric', 'stem' => 'S', 'correct' => '1,5', 'unit' => 'm', 'equivalent_units' => true];

        self::assertSame(['expected' => '1.5', 'tolerance' => '0', 'unit' => 'm', 'equivalent_units' => true], QuestionRows::question($row)->interaction->toArray());
        self::assertSame(['expected' => '1.5', 'tolerance' => '0', 'unit' => 'L'], QuestionRows::question([...$row, 'unit' => 'l', 'equivalent_units' => false])->interaction->toArray());
        self::assertSame(['expected' => '1.5', 'tolerance' => '0'], QuestionRows::question([...$row, 'unit' => null, 'equivalent_units' => null])->interaction->toArray());
        $this->assertRefused([...$row, 'unit' => 'yd'], 'unit', 'A numeric question takes one of the units mm, cm, dm, m, km, mg, g, kg, t, ms, s, min, h, d, mL, cL, dL, L.');
        $this->assertRefused([...$row, 'unit' => ' '], 'equivalent_units', 'Only a numeric question with a unit admits equivalent units.');
    }

    /**
     * @return iterable<string, array{string, int, int}>
     */
    public static function boundsOfTheChoices(): iterable
    {
        yield 'a choice question' => ['single_choice', 50, 1];
        yield 'an ordering question' => ['ordering', 30, 0];
    }

    #[DataProvider('boundsOfTheChoices')]
    public function testTheChoicesOfARowAreBounded(string $type, int $max, int $correct): void
    {
        $row = static fn (int $count): array => ['question_id' => 'q', 'type' => $type, 'stem' => 'S', 'choices' => implode('|', array_map(static fn (int $n): string => 'C'.$n, range(1, $count))), 'correct' => 0 === $correct ? '' : (string) $correct];

        $choices = QuestionRows::question($row($max))->interaction->toArray()[0 === $correct ? 'items' : 'choices'];
        self::assertIsArray($choices);
        self::assertCount($max, $choices);
        $this->assertRefused($row($max + 1), 'choices', \sprintf('A question has 2 to %d choices.', $max));
    }

    public function testAShortAnswerIsTwoHundredCharactersAtMost(): void
    {
        self::assertSame(200, QuestionRows::question(['question_id' => 'q', 'type' => 'short_answer', 'stem' => 'S', 'correct' => 'Hugo'])->interaction->toArray()['max_length']);
    }

    public function testThePatternsOfAShortAnswerAndTheirPercent(): void
    {
        $question = QuestionRows::question(['question_id' => 'q', 'type' => 'short_answer', 'stem' => 'S', 'correct' => "Hugo|Pari* =50|a=50x|Vic\ntor=40", 'partial_credit' => 'per_part']);

        self::assertSame([
            ['pattern' => 'Hugo', 'percent' => 100],
            ['pattern' => 'Pari*', 'percent' => 50],
            ['pattern' => 'a=50x', 'percent' => 100],
            ['pattern' => "Vic\ntor", 'percent' => 40],
        ], $question->interaction->toArray()['patterns']);
    }

    public function testTrueOrFalseInEnglishOrInFrench(): void
    {
        foreach (['true' => true, 'VRAI' => true, 'False' => false, 'faux' => false] as $cell => $truth) {
            self::assertSame($truth, QuestionRows::question(['question_id' => 'q', 'type' => 'true_false', 'stem' => 'S', 'correct' => $cell])->interaction->toArray()['correct'], $cell);
        }
    }

    public function testThePairsOfAMatchingQuestion(): void
    {
        $question = QuestionRows::question(['question_id' => 'q', 'type' => 'matching', 'stem' => 'S', 'choices' => ' A = B = C | Two = 2 ']);

        self::assertSame([['id' => '1', 'text' => 'A'], ['id' => '2', 'text' => 'Two']], $question->interaction->toArray()['premises']);
        self::assertSame([['id' => '1', 'text' => 'B = C'], ['id' => '2', 'text' => '2']], $question->interaction->toArray()['targets']);
        self::assertSame(['1' => '1', '2' => '2'], $question->interaction->toArray()['pairs']);
    }

    public function testAPairWithoutItsPremiseOrItsTargetIsRefused(): void
    {
        foreach ([' = X|B = Y', 'A = |B = Y', 'A|B = Y', ' = '] as $choices) {
            $this->assertRefused(['question_id' => 'q', 'type' => 'matching', 'stem' => 'S', 'choices' => $choices], 'choices', 'Each pair of a matching question is written "premise = target".');
        }
    }

    public function testAMatchingQuestionHasThirtyPremisesAtMost(): void
    {
        $row = static fn (int $count): array => ['question_id' => 'q', 'type' => 'matching', 'stem' => 'S', 'choices' => implode('|', array_map(static fn (int $n): string => 'P'.$n.' = T'.$n, range(1, $count)))];

        $premises = QuestionRows::question($row(30))->interaction->toArray()['premises'];
        self::assertIsArray($premises);
        self::assertCount(30, $premises);
        $this->assertRefused($row(31), 'choices', 'A question has 2 to 30 choices.');
    }

    /**
     * @param array<string, string|int|bool|null> $row
     */
    private function assertRefused(array $row, string $column, string $detail): void
    {
        try {
            QuestionRows::question($row);
            self::fail('The row is refused.');
        } catch (InvalidRow $invalidRow) {
            self::assertSame([$column, $detail], [$invalidRow->column, $invalidRow->getMessage()]);
        }
    }
}
