<?php

declare(strict_types=1);

namespace Phil\Assessment\Tests\Unit\Interaction;

use Phil\Assessment\Exception\InvalidAnswer;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Interaction\AnswerPattern;
use Phil\Assessment\Interaction\ClozeInteraction;
use Phil\Assessment\Interaction\EssayInteraction;
use Phil\Assessment\Interaction\Gap;
use Phil\Assessment\Interaction\NumericInteraction;
use Phil\Assessment\Interaction\ShortAnswerInteraction;
use Phil\Assessment\Interaction\TextMatch;
use Phil\Assessment\Question\Answer;
use Phil\Assessment\Question\PartialCredit;
use Phil\Assessment\Question\QuestionType;
use Phil\Assessment\Score\Credit;
use Phil\Assessment\Score\Decimal;
use Phil\Assessment\Score\Fraction;
use Phil\Assessment\Score\Step;
use Phil\Assessment\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShortAnswerInteraction::class)]
#[CoversClass(AnswerPattern::class)]
#[CoversClass(TextMatch::class)]
#[CoversClass(NumericInteraction::class)]
#[CoversClass(ClozeInteraction::class)]
#[CoversClass(Gap::class)]
#[CoversClass(EssayInteraction::class)]
final class TextInteractionsTest extends TestCase
{
    public function testAShortAnswerGetsTheShareOfTheBestPatternItMatches(): void
    {
        $interaction = Samples::shortAnswer()->interaction;

        self::assertSame(QuestionType::ShortAnswer, $interaction->type());
        self::assertSame(PartialCredit::PerPart, $interaction->partialCredit());
        self::assertTrue($interaction->score($interaction->answer('  victor   HUGO '))->isFull());
        self::assertEquals([new Step('short_answer.match', ['pattern' => 1, 'percent' => 100])], $interaction->score($interaction->answer('Victor Hugo'))->steps);

        $half = $interaction->score($interaction->answer('V. Hugo'));
        self::assertSame('1/2', $half->share?->toString());
        self::assertEquals([new Step('short_answer.match', ['pattern' => 2, 'percent' => 50])], $half->steps);

        $none = $interaction->score($interaction->answer('Zola'));
        self::assertTrue($none->share?->isZero());
        self::assertEquals([new Step('short_answer.no_match')], $none->steps);
        self::assertTrue($interaction->score($interaction->answer('Hugo Victor'))->share?->isZero());
    }

    public function testTheBestPatternWinsWhateverItsPlace(): void
    {
        $interaction = new ShortAnswerInteraction([new AnswerPattern('z*', 10), new AnswerPattern('a*', 60), new AnswerPattern('ab', 100)], partialCredit: PartialCredit::PerPart);

        self::assertTrue($interaction->score(new Answer('ab'))->isFull());
        self::assertEquals([new Step('short_answer.match', ['pattern' => 3, 'percent' => 100])], $interaction->score(new Answer('ab'))->steps);
        self::assertSame('3/5', $interaction->score(new Answer('abc'))->share?->toString());
        self::assertSame('1/10', $interaction->score(new Answer('zz'))->share?->toString());
    }

    public function testOfTwoPatternsWorthAsMuchTheFirstIsSaid(): void
    {
        $interaction = new ShortAnswerInteraction([new AnswerPattern('a*', 99), new AnswerPattern('*b', 99)], partialCredit: PartialCredit::PerPart);

        self::assertEquals(Credit::of(Fraction::percent(99), [new Step('short_answer.match', ['pattern' => 1, 'percent' => 99])]), $interaction->score(new Answer('ab')));
        self::assertEquals([new Step('short_answer.match', ['pattern' => 2, 'percent' => 99])], $interaction->score(new Answer('bb'))->steps);
    }

    public function testAShortAnswerIgnoresTheCaseAndIsTwoHundredCharactersByDefault(): void
    {
        $interaction = new ShortAnswerInteraction([new AnswerPattern('NaCl')]);

        self::assertFalse($interaction->caseSensitive);
        self::assertSame(200, $interaction->maxLength);
    }

    public function testACaseSensitiveShortAnswerKeepsTheCase(): void
    {
        $interaction = new ShortAnswerInteraction([new AnswerPattern('NaCl')], true);

        self::assertTrue($interaction->score(new Answer('NaCl'))->isFull());
        self::assertTrue($interaction->score(new Answer('nacl'))->share?->isZero());
        self::assertSame(PartialCredit::AllOrNothing, $interaction->partialCredit());
    }

    public function testAPatternIsLiteralBesidesItsWildcards(): void
    {
        self::assertTrue(TextMatch::matches('a.c', 'a.c', false));
        self::assertFalse(TextMatch::matches('a.c', 'abc', false));
        self::assertTrue(TextMatch::matches('(x)*', '(x) y', false));
        self::assertTrue(TextMatch::matches('a/b', 'a/b', false));
        self::assertTrue(TextMatch::matches('Été', 'été', false));
        self::assertFalse(TextMatch::matches('Été', 'été', true));
        self::assertTrue(TextMatch::matches('line*', "line\nbreak", false));
        self::assertSame('a b', TextMatch::normalize("  a \t\n b ", true));
    }

    public function testTheRulesOfAShortAnswer(): void
    {
        $refused = [
            'A short answer accepts 1 to 20 patterns.' => static fn (): ShortAnswerInteraction => new ShortAnswerInteraction([]),
            'A short answer is 1 to 1000 characters long at most.' => static fn (): ShortAnswerInteraction => new ShortAnswerInteraction([new AnswerPattern('a')], false, 0),
            'A short answer marked all or nothing accepts only patterns worth 100 percent.' => static fn (): ShortAnswerInteraction => new ShortAnswerInteraction([new AnswerPattern('a', 50)]),
            'A short_answer question does not share its points as "right_minus_wrong".' => static fn (): ShortAnswerInteraction => new ShortAnswerInteraction([new AnswerPattern('a')], partialCredit: PartialCredit::RightMinusWrong),
            'An accepted pattern gives 1 to 100 percent of the points.' => static fn (): AnswerPattern => new AnswerPattern('a', 0),
            'A pattern holds text besides "*", 200 characters at most and 3 "*" at most.' => static fn (): AnswerPattern => new AnswerPattern('**'),
        ];

        foreach ($refused as $message => $build) {
            try {
                $build();
                self::fail($message);
            } catch (InvalidQuestion $invalidQuestion) {
                self::assertSame($message, $invalidQuestion->getMessage());
            }
        }

        foreach (['a****', str_repeat('a', 201), ' * ', "\xff"] as $index => $pattern) {
            try {
                new AnswerPattern($pattern);
                self::fail('Refused pattern '.$index);
            } catch (InvalidQuestion) {
                self::addToAssertionCount(1);
            }
        }

        try {
            new AnswerPattern('a', 101);
            self::fail('101 percent');
        } catch (InvalidQuestion) {
            self::addToAssertionCount(1);
        }

        self::assertSame(1, new AnswerPattern('a', 1)->percent);
        self::assertSame(1, new ShortAnswerInteraction([new AnswerPattern('a')], false, 1)->maxLength);
        self::assertCount(20, new ShortAnswerInteraction(array_fill(0, 20, new AnswerPattern('a***')), false, 1000)->patterns);
        self::assertSame(200, mb_strlen(new AnswerPattern(str_repeat('é', 200))->pattern));

        $this->expectException(InvalidQuestion::class);

        new ShortAnswerInteraction(array_fill(0, 21, new AnswerPattern('a')), false, 1001);
    }

    public function testAShortAnswerIsATextWithinItsLength(): void
    {
        $interaction = Samples::shortAnswer()->interaction;

        self::assertSame(str_repeat('é', 100), $interaction->answer(str_repeat('é', 100))->value);

        foreach ([[str_repeat('é', 101), 'answer.too_long'], [['a'], 'answer.not_text'], ["\xff", 'answer.not_text']] as [$input, $reason]) {
            try {
                $interaction->answer($input);
                self::fail($reason);
            } catch (InvalidAnswer $invalidAnswer) {
                self::assertSame($reason, $invalidAnswer->reason);
            }
        }

        self::assertSame(['max_length' => 100], $interaction->presentation('seed'));
        self::assertSame(['patterns' => [['pattern' => 'Victor Hugo', 'percent' => 100], ['pattern' => '*Hugo', 'percent' => 50]]], $interaction->solution());
        self::assertSame(['patterns' => [['pattern' => 'Victor Hugo', 'percent' => 100], ['pattern' => '*Hugo', 'percent' => 50]], 'case_sensitive' => false, 'max_length' => 100, 'partial_credit' => 'per_part'], $interaction->toArray());
    }

    public function testANumberWithinTheToleranceBothEndsIncluded(): void
    {
        $interaction = Samples::numeric()->interaction;

        self::assertSame(QuestionType::Numeric, $interaction->type());
        self::assertSame(PartialCredit::AllOrNothing, $interaction->partialCredit());

        foreach (['3.13' => true, '3.15' => true, '3,14' => true, ' 3.140 ' => true, '3.151' => false, '3.129999' => false, '-3.14' => false] as $answer => $right) {
            $credit = $interaction->score($interaction->answer($answer));
            self::assertSame($right, $credit->isFull(), $answer);
            self::assertEquals([new Step($right ? 'numeric.within' : 'numeric.outside', ['tolerance' => '0.01'])], $credit->steps);
        }

        self::assertSame('3.14', $interaction->answer('3,140')->value);
        self::assertTrue(new NumericInteraction(Decimal::of('2'), Decimal::zero())->score(new Answer('2'))->isFull());
        self::assertSame([], $interaction->presentation('seed'));
        self::assertSame(['expected' => '3.14', 'tolerance' => '0.01'], $interaction->solution());
        self::assertSame(['expected' => '3.14', 'tolerance' => '0.01'], $interaction->toArray());
    }

    public function testANumericAnswerIsANumber(): void
    {
        foreach (['pi', '1e3', 3.14, ''] as $input) {
            try {
                Samples::numeric()->interaction->answer($input);
                self::fail('Not a number.');
            } catch (InvalidAnswer $invalidAnswer) {
                self::assertSame('answer.not_a_number', $invalidAnswer->reason);
            }
        }

        $this->expectExceptionMessageIsOrContains('The tolerance of a numeric question is zero or more.');

        new NumericInteraction(Decimal::of('1'), Decimal::of('-0.1'));
    }

    public function testAClozeQuestionMarksEachGap(): void
    {
        $interaction = Samples::cloze()->interaction;

        self::assertSame(QuestionType::Cloze, $interaction->type());
        self::assertSame(PartialCredit::PerPart, $interaction->partialCredit());
        self::assertTrue($interaction->score($interaction->answer(['colour' => ' Azure ', 'city' => 'Paris']))->isFull());

        $half = $interaction->score($interaction->answer(['colour' => 'BLUE', 'city' => 'paris']));
        self::assertSame('1/2', $half->share?->toString());
        self::assertEquals([new Step('cloze.right', ['count' => 1, 'of' => 2])], $half->steps);
        self::assertSame(['colour' => 'red'], $interaction->answer(['colour' => 'red', 'city' => '  ', 'other' => 'x'])->value);
        self::assertTrue($interaction->score($interaction->answer(['colour' => 'red']))->share?->isZero());
    }

    public function testAClozeQuestionAllOrNothing(): void
    {
        $interaction = new ClozeInteraction('[[a]] and [[b]]', ['a' => new Gap(['x']), 'b' => new Gap(['y'])]);

        self::assertTrue($interaction->score(new Answer(['a' => 'x']))->share?->isZero());
        self::assertTrue($interaction->score(new Answer(['a' => 'x', 'b' => 'y']))->isFull());
    }

    public function testTheScreenGetsTheTextCutAtTheGaps(): void
    {
        $interaction = Samples::cloze()->interaction;

        self::assertSame(['segments' => [['text' => 'The '], ['gap' => 'colour'], ['text' => ' sky over '], ['gap' => 'city'], ['text' => '.']]], $interaction->presentation('seed'));
        self::assertSame(['gaps' => ['colour' => ['blue', 'azure'], 'city' => ['Paris']]], $interaction->solution());
        self::assertSame([
            'text' => 'The [[colour]] sky over [[city]].',
            'gaps' => ['colour' => ['accepted' => ['blue', 'azure'], 'case_sensitive' => false], 'city' => ['accepted' => ['Paris'], 'case_sensitive' => true]],
            'partial_credit' => 'per_part',
        ], $interaction->toArray());
    }

    public function testAClozeAnswerFillsAGapAtLeast(): void
    {
        $interaction = Samples::cloze()->interaction;

        foreach ([['colour' => ' '], 'blue', ['colour' => str_repeat('a', 101)], ['colour' => ['a']]] as $input) {
            try {
                $interaction->answer($input);
                self::fail('Not an answer of the gaps.');
            } catch (InvalidAnswer $invalidAnswer) {
                self::assertContains($invalidAnswer->reason, ['answer.no_gap', 'answer.not_gaps', 'answer.too_long', 'answer.not_text']);
            }
        }

        try {
            $interaction->answer('blue');
            self::fail('Not gaps.');
        } catch (InvalidAnswer $invalidAnswer) {
            self::assertSame('answer.not_gaps', $invalidAnswer->reason);
        }
    }

    public function testTheRulesOfAClozeQuestion(): void
    {
        $gap = new Gap(['x']);
        $refused = [
            'gap not written' => static fn (): ClozeInteraction => new ClozeInteraction('no gap', ['a' => $gap]),
            'gap not declared' => static fn (): ClozeInteraction => new ClozeInteraction('[[a]] [[b]]', ['a' => $gap]),
            'gap written twice' => static fn (): ClozeInteraction => new ClozeInteraction('[[a]] [[a]]', ['a' => $gap]),
            'partial credit' => static fn (): ClozeInteraction => new ClozeInteraction('[[a]]', ['a' => $gap], PartialCredit::RightMinusWrong),
            'empty gap' => static fn (): Gap => new Gap([]),
            'eleven texts' => static fn (): Gap => new Gap(array_fill(0, 11, 'x')),
            'blank text' => static fn (): Gap => new Gap([' ']),
            'wildcard' => static fn (): Gap => new Gap(['a*']),
            'long text' => static fn (): Gap => new Gap([str_repeat('a', 101)]),
            'not UTF-8' => static fn (): Gap => new Gap(["\xff"]),
        ];

        foreach ($refused as $case => $build) {
            try {
                $build();
                self::fail($case);
            } catch (InvalidQuestion) {
                self::addToAssertionCount(1);
            }
        }

        self::assertCount(10, new Gap(array_fill(0, 10, str_repeat('a', 100)))->accepted);
        self::assertSame([str_repeat('é', 100)], new Gap([str_repeat('é', 100)])->accepted);
        $this->assertRefusedWith('The text of a cloze question must be non-empty and 10000 characters at most.', static fn (): ClozeInteraction => new ClozeInteraction('[[a]]'.str_repeat('a', 10_000), ['a' => $gap]));
        $text = implode(' ', array_map(static fn (int $index): string => '[[g'.$index.']]', range(1, 30)));
        $gaps = [];

        foreach (range(1, 30) as $index) {
            $gaps['g'.$index] = $gap;
        }

        self::assertCount(30, new ClozeInteraction($text, $gaps)->gaps);

        $this->expectExceptionMessageIsOrContains('Each of the 1 to 30 gaps of a cloze question is written once in its text as [[id]], and declared.');

        new ClozeInteraction($text.' [[g31]]', [...$gaps, 'g31' => $gap]);
    }

    public function testTheBoundsOfAnEssay(): void
    {
        self::assertSame(10_000, new EssayInteraction()->maxLength);
        self::assertSame(1, new EssayInteraction(1)->maxLength);
        $this->assertRefusedWith('An essay is 1 to 50,000 characters long at most.', static fn (): EssayInteraction => new EssayInteraction(0));
        $this->assertRefusedWith('The guidance of an essay must be 10000 characters at most.', static fn (): EssayInteraction => new EssayInteraction(guidance: str_repeat('a', 10_001)));
    }

    private function assertRefusedWith(string $message, callable $build): void
    {
        try {
            $build();
            self::fail($message);
        } catch (InvalidQuestion $invalidQuestion) {
            self::assertSame($message, $invalidQuestion->getMessage());
        }
    }

    public function testAnEssayWaitsForAPerson(): void
    {
        $interaction = Samples::essay()->interaction;

        self::assertSame(QuestionType::Essay, $interaction->type());
        self::assertSame(PartialCredit::PerPart, $interaction->partialCredit());
        self::assertTrue($interaction->score($interaction->answer('Because of scattering.'))->isPending());
        self::assertSame(['max_length' => 2000], $interaction->presentation('seed'));
        self::assertSame([], $interaction->solution());
        self::assertSame(['max_length' => 2000, 'guidance' => 'Rayleigh scattering is expected.'], $interaction->toArray());

        foreach ([' ', str_repeat('a', 2001)] as $input) {
            try {
                $interaction->answer($input);
                self::fail('Refused essay.');
            } catch (InvalidAnswer $invalidAnswer) {
                self::assertContains($invalidAnswer->reason, ['answer.empty', 'answer.too_long']);
            }
        }

        self::assertSame(50_000, new EssayInteraction(50_000)->maxLength);

        foreach ([0, 50_001] as $length) {
            try {
                new EssayInteraction($length);
                self::fail('Refused length.');
            } catch (InvalidQuestion $invalidQuestion) {
                self::assertSame('An essay is 1 to 50,000 characters long at most.', $invalidQuestion->getMessage());
            }
        }
    }
}
