<?php

declare(strict_types=1);

namespace Phil\Assessment\Tests\Unit\Interaction;

use Phil\Assessment\Exception\InvalidAnswer;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Interaction\ChoiceInteraction;
use Phil\Assessment\Question\Choice;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChoiceInteraction::class)]
final class ChoiceRulesTest extends TestCase
{
    /**
     * @return iterable<string, array{list<string>, bool, string}>
     */
    public static function wrongRightChoices(): iterable
    {
        $distinct = 'The right choices are distinct choices of the question, one at least.';

        yield 'none, several allowed' => [[], true, $distinct];
        yield 'none, one allowed' => [[], false, $distinct];
        yield 'an unknown choice' => [['z'], false, $distinct];
        yield 'an unknown choice among known ones' => [['a', 'z'], true, $distinct];
        yield 'the same choice twice' => [['a', 'a'], true, $distinct];
        yield 'two for a single choice' => [['a', 'b'], false, 'A single choice has exactly one right choice.'];
    }

    /**
     * @param list<string> $correct
     */
    #[DataProvider('wrongRightChoices')]
    public function testTheRightChoicesOfAQuestion(array $correct, bool $multiple, string $message): void
    {
        $this->expectExceptionObject(InvalidQuestion::because($message));

        new ChoiceInteraction($this->choices(), $correct, $multiple);
    }

    public function testSeveralChoicesMayHaveOneRightChoice(): void
    {
        self::assertSame(['b'], new ChoiceInteraction($this->choices(), ['b'], true)->correct);
    }

    /**
     * @return iterable<string, array{mixed, bool, string}>
     */
    public static function unreadableAnswers(): iterable
    {
        yield 'nothing, one allowed' => [[], false, 'answer.no_choice'];
        yield 'nothing, several allowed' => [[], true, 'answer.no_choice'];
        yield 'choices by key' => [['first' => 'a'], true, 'answer.no_choice'];
        yield 'a number' => [3, false, 'answer.no_choice'];
        yield 'an unknown choice' => [['z'], true, 'answer.unknown_choice'];
        yield 'not an identifier' => [[1], true, 'answer.unknown_choice'];
        yield 'two for a single choice' => [['a', 'b'], false, 'answer.one_choice'];
    }

    #[DataProvider('unreadableAnswers')]
    public function testAnAnswerItCannotRead(mixed $input, bool $multiple, string $reason): void
    {
        $interaction = new ChoiceInteraction($this->choices(), ['a'], $multiple);

        try {
            $interaction->answer($input);
            self::fail('The answer is refused.');
        } catch (InvalidAnswer $invalidAnswer) {
            self::assertSame($reason, $invalidAnswer->reason);
        }
    }

    public function testTheChoicesOfAnAnswerAreKeptOnceInTheOrderOfTheQuestion(): void
    {
        $interaction = new ChoiceInteraction($this->choices(), ['a', 'c'], true);

        self::assertSame(['a', 'c'], $interaction->answer(['c', 'a', 'c'])->value);
        self::assertSame(['c'], $interaction->answer(['c'])->value);
        self::assertSame(['b'], new ChoiceInteraction($this->choices(), ['a'])->answer('b')->value);
    }

    /**
     * @return list<Choice>
     */
    private function choices(): array
    {
        return [new Choice('a', 'A'), new Choice('b', 'B'), new Choice('c', 'C')];
    }
}
