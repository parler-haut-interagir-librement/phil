<?php

declare(strict_types=1);

namespace Phil\Assessment\Tests\Unit\Interaction;

use Phil\Assessment\Exception\InvalidAnswer;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Format\Fields;
use Phil\Assessment\Interaction\ChoiceInteraction;
use Phil\Assessment\Interaction\DrawShortfall;
use Phil\Assessment\Question\Choice;
use Phil\Assessment\Question\PartialCredit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChoiceInteraction::class)]
#[CoversClass(DrawShortfall::class)]
final class ChoiceDrawTest extends TestCase
{
    private const array CITIES = ['quebec', 'montreal', 'gatineau', 'laval', 'sherbrooke', 'levis'];

    public function testEachAttemptShowsTheRightChoiceOnceAndDistinctWrongOnes(): void
    {
        $capital = $this->capital(4);
        $draws = [];

        foreach (range(1, 40) as $attempt) {
            $shown = $this->ids($capital->shown('attempt-'.$attempt));

            self::assertCount(4, $shown);
            self::assertCount(4, array_unique($shown));
            self::assertSame(['quebec'], array_values(array_intersect($shown, ['quebec'])));
            self::assertSame(array_values(array_intersect(self::CITIES, $shown)), $shown, "The author's order is kept.");
            $draws[implode(',', $shown)] = true;
        }

        self::assertGreaterThan(1, \count($draws), 'Different attempts draw different wrong choices.');
        self::assertSame($this->ids($capital->shown('attempt-7')), $this->ids($capital->shown('attempt-7')), 'An attempt draws the same choices on every page.');
        self::assertNull($capital->drawShortfall());
    }

    public function testTheDrawIsWhatTheScreenShows(): void
    {
        $capital = $this->capital(3);

        self::assertSame(Fields::writeChoices($capital->shown('seed')), $capital->presentation('seed')['choices']);
        self::assertFalse($capital->presentation('seed')['multiple']);
        self::assertSame(['correct' => ['quebec']], $capital->solution());
    }

    public function testAnAnswerMayOnlyChooseAChoiceTheAttemptShowed(): void
    {
        $capital = $this->capital(2);
        $shown = $this->ids($capital->shown('seed'));
        $hidden = array_first(array_diff(self::CITIES, $shown));
        $wrong = array_first(array_diff($shown, ['quebec']));

        self::assertSame(['quebec'], $capital->answerShown('quebec', 'seed')->list());
        self::assertSame([$wrong], $capital->answerShown($wrong, 'seed')->list());
        self::assertSame([$hidden], $capital->answer($hidden)->list(), 'answer() still reads every choice of the question.');

        try {
            $capital->answerShown($hidden, 'seed');
            self::fail('A choice left out of the draw is refused.');
        } catch (InvalidAnswer $invalidAnswer) {
            self::assertSame('answer.unknown_choice', $invalidAnswer->reason);
        }

        $this->expectException(InvalidAnswer::class);
        $capital->answerShown('rimouski', 'seed');
    }

    public function testAPoolTooSmallShowsEveryChoiceAndReportsHowShortItFalls(): void
    {
        $short = new ChoiceInteraction([new Choice('quebec', 'Québec'), new Choice('montreal', 'Montréal')], ['quebec'], draw: 4);
        $shortfall = $short->drawShortfall();

        self::assertSame(['quebec', 'montreal'], $this->ids($short->shown('seed')));
        self::assertNotNull($shortfall);
        self::assertSame(2, $shortfall->available);
        self::assertSame(4, $shortfall->requested);
        self::assertSame(['montreal'], $short->answerShown('montreal', 'seed')->list());
    }

    public function testAPoolOfExactlyTheDrawShowsEveryChoiceWithoutShortfall(): void
    {
        $capital = $this->capital(6);

        self::assertSame(self::CITIES, $this->ids($capital->shown('seed')));
        self::assertNull($capital->drawShortfall());
        self::assertSame(self::CITIES, $this->ids($this->capital(null)->shown('seed')));
        self::assertNull($this->capital(null)->drawShortfall());
    }

    public function testTheDrawIsWrittenAndReadInTheExchangeFormat(): void
    {
        $capital = $this->capital(4);
        $fields = $capital->toArray();

        self::assertSame(4, $fields['draw']);
        self::assertSame(4, ChoiceInteraction::fromFields(Fields::of($fields, 'question'), false)->draw);
        self::assertArrayNotHasKey('draw', $this->capital(null)->toArray());
        self::assertNull(ChoiceInteraction::fromFields(Fields::of($this->capital(null)->toArray(), 'question'), false)->draw);
    }

    public function testOnlyASingleChoiceDrawsTwoChoicesAtLeast(): void
    {
        new ChoiceInteraction([new Choice('a', 'A'), new Choice('b', 'B')], ['a'], draw: 2);

        foreach ([1, 0, -3] as $draw) {
            try {
                new ChoiceInteraction([new Choice('a', 'A'), new Choice('b', 'B')], ['a'], draw: $draw);
                self::fail(\sprintf('A draw of %d is refused.', $draw));
            } catch (InvalidQuestion $invalidQuestion) {
                self::assertSame('Only a single choice draws its choices, two at least.', $invalidQuestion->getMessage());
            }
        }

        $this->expectExceptionObject(InvalidQuestion::because('Only a single choice draws its choices, two at least.'));
        new ChoiceInteraction([new Choice('a', 'A'), new Choice('b', 'B'), new Choice('c', 'C')], ['a', 'b'], true, PartialCredit::AllOrNothing, 2);
    }

    private function capital(?int $draw): ChoiceInteraction
    {
        return new ChoiceInteraction(
            array_map(static fn (string $city): Choice => new Choice($city, ucfirst($city)), self::CITIES),
            ['quebec'],
            draw: $draw,
        );
    }

    /**
     * @param list<Choice> $choices
     *
     * @return list<string>
     */
    private function ids(array $choices): array
    {
        return array_map(static fn (Choice $choice): string => $choice->id, $choices);
    }
}
