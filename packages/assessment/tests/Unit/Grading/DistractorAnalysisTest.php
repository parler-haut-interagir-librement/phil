<?php

declare(strict_types=1);

namespace Phil\Assessment\Tests\Unit\Grading;

use DateTimeImmutable;
use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Attempt\AttemptItem;
use Phil\Assessment\Attempt\EndReason;
use Phil\Assessment\Attempt\ItemTry;
use Phil\Assessment\Attempt\ManualMark;
use Phil\Assessment\Bank\InMemoryQuestionRepository;
use Phil\Assessment\Definition\Behaviour;
use Phil\Assessment\Exception\UnknownQuestion;
use Phil\Assessment\Grading\ChoiceCount;
use Phil\Assessment\Grading\DistractorAnalysis;
use Phil\Assessment\Grading\DistractorTable;
use Phil\Assessment\Interaction\ChoiceInteraction;
use Phil\Assessment\Interaction\TrueFalseInteraction;
use Phil\Assessment\Question\Answer;
use Phil\Assessment\Question\Choice;
use Phil\Assessment\Question\Question;
use Phil\Assessment\Score\Decimal;
use Phil\Assessment\Tests\Fixtures\Bank;
use Phil\Assessment\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DistractorAnalysis::class)]
#[CoversClass(DistractorTable::class)]
#[CoversClass(ChoiceCount::class)]
final class DistractorAnalysisTest extends TestCase
{
    private DateTimeImmutable $now;

    private InMemoryQuestionRepository $bank;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2026-12-08 10:00:00 UTC');
        $this->bank = Bank::filled();
    }

    public function testEachOptionIsCountedInTheStrongerAndTheWeakerGroups(): void
    {
        // Eleven attempts ranked by their essay, from 100 to 0 by tens, which the other questions cannot reorder: groups
        // of 3.
        $answers = [
            0 => ['lyon', ['a', 'b', 'd'], 'false'],
            1 => ['lyon', ['a', 'c'], 'false'],
            2 => ['paris', ['c'], 'false'],
            8 => ['paris', ['a'], 'true'],
            9 => ['nice', ['b'], 'true'],
            10 => [null, ['c', 'd'], 'true'],
        ];
        $attempts = [];

        foreach (range(0, 10) as $index) {
            [$capital, $primes, $earth] = $answers[$index] ?? ['paris', ['a', 'b', 'd'], 'true'];
            $attempts[] = $this->endedAttempt(\sprintf('a%02d', $index), (string) (100 - 10 * $index), [
                'capital' => null === $capital ? [] : [[$capital]],
                'primes' => [$primes],
                'earth' => [$earth],
                'pi' => ['3.14'],
            ]);
        }

        $tables = DistractorAnalysis::of($attempts, $this->bank);

        self::assertSame(['capital', 'earth', 'primes'], array_map(static fn (DistractorTable $table): string => $table->question, $tables));
        [$capital, $earth, $primes] = $tables;

        self::assertSame(1, $capital->version);
        self::assertSame(11, $capital->attempts);
        self::assertSame(3, $capital->group);
        self::assertSame([['paris', 'Paris', true, 1, 1], ['lyon', 'Lyon', false, 2, 0], ['nice', 'Nice', false, 0, 1]], $this->rows($capital));
        self::assertSame(0, $capital->upperOmitted);
        self::assertSame(1, $capital->lowerOmitted);
        self::assertSame(['lyon'], array_map(static fn (ChoiceCount $count): string => $count->choice, $capital->toReview()));

        self::assertSame([['true', 'true', true, 0, 3], ['false', 'false', false, 3, 0]], $this->rows($earth));
        self::assertSame(['false'], array_map(static fn (ChoiceCount $count): string => $count->choice, $earth->toReview()));

        self::assertSame([['a', '2', true, 2, 1], ['b', '3', true, 1, 1], ['c', '4', false, 2, 1], ['d', '5', true, 1, 1]], $this->rows($primes));
        self::assertSame(['c'], array_map(static fn (ChoiceCount $count): string => $count->choice, $primes->toReview()));
        self::assertSame(0, $primes->lowerOmitted);
        self::assertSame([[3, 3], [3, 3], [3, 3], [3, 3]], array_map(static fn (ChoiceCount $count): array => [$count->upperShown, $count->lowerShown], $primes->choices));
    }

    public function testAChoiceLeftOutOfTheDrawCountsOnlyWhereItWasShown(): void
    {
        $interaction = new ChoiceInteraction([new Choice('a', 'A'), new Choice('b', 'B'), new Choice('c', 'C'), new Choice('d', 'D'), new Choice('e', 'E')], ['a'], draw: 2);
        $this->bank->add(new Question('city', 1, 'Which?', $interaction));
        $attempts = [];

        foreach (range(0, 7) as $index) {
            $attempts[] = $this->endedAttempt('a'.$index, (string) (80 - 10 * $index), ['city' => [['a']]]);
        }

        $table = DistractorAnalysis::of($attempts, $this->bank)[0];
        $shown = static fn (Attempt $attempt): array => array_map(static fn (Choice $choice): string => $choice->id, $interaction->shown($attempt->seedFor('city')));
        $expected = [];

        foreach (['a', 'b', 'c', 'd', 'e'] as $choice) {
            $expected[] = [
                \count(array_filter(\array_slice($attempts, 0, 2), static fn (Attempt $attempt): bool => \in_array($choice, $shown($attempt), true))),
                \count(array_filter(\array_slice($attempts, 6), static fn (Attempt $attempt): bool => \in_array($choice, $shown($attempt), true))),
            ];
        }

        self::assertSame(2, $table->group);
        self::assertSame($expected, array_map(static fn (ChoiceCount $count): array => [$count->upperShown, $count->lowerShown], $table->choices));
        self::assertSame([2, 2], $expected[0]);
        self::assertSame([2, 2], [array_sum(array_column(\array_slice($expected, 1), 0)), array_sum(array_column(\array_slice($expected, 1), 1))]);
    }

    public function testAWrongChoiceIsReviewedOnTheShareOfTheAttemptsShownIt(): void
    {
        self::assertTrue(new ChoiceCount('b', 'B', false, 1, 1, 1, 3)->deservesReview());
        self::assertFalse(new ChoiceCount('b', 'B', false, 1, 2, 2, 4)->deservesReview());
        self::assertFalse(new ChoiceCount('b', 'B', false, 1, 1, 3, 1)->deservesReview());
        self::assertFalse(new ChoiceCount('b', 'B', true, 1, 1, 1, 3)->deservesReview());
    }

    public function testTheQuestionDoesNotRankTheAttemptsItIsJudgedBy(): void
    {
        // Twenty points for Paris would put "d" first by its total; without the question, the essay ranks "a" first.
        $attempts = [];

        foreach (['a' => ['lyon', '4'], 'b' => ['nice', '3'], 'c' => ['nice', '2'], 'd' => ['paris', '1']] as $id => [$choice, $essay]) {
            $attempts[] = $this->endedAttempt($id, $essay, ['capital' => [[$choice]]], capitalPoints: 20);
        }

        $table = DistractorAnalysis::of($attempts, $this->bank)[0];

        self::assertSame([['paris', 'Paris', true, 0, 1], ['lyon', 'Lyon', false, 1, 0], ['nice', 'Nice', false, 0, 0]], $this->rows($table));
    }

    public function testFourAttemptsAtLeastAndTiesFollowTheIdentifier(): void
    {
        $attempts = [];

        foreach (['d' => 'paris', 'a' => 'lyon', 'c' => 'nice', 'b' => 'nice'] as $id => $choice) {
            $attempts[] = $this->endedAttempt($id, '5', ['capital' => [[$choice]]]);
        }

        self::assertSame([], DistractorAnalysis::of(\array_slice($attempts, 0, 3), $this->bank));

        $table = DistractorAnalysis::of($attempts, $this->bank)[0];

        self::assertSame(4, $table->attempts);
        self::assertSame(1, $table->group);
        self::assertSame([['paris', 'Paris', true, 0, 1], ['lyon', 'Lyon', false, 1, 0], ['nice', 'Nice', false, 0, 0]], $this->rows($table));
    }

    public function testAnInteractiveAttemptCountsItsFirstTry(): void
    {
        $attempts = [];

        foreach (['a', 'b', 'c', 'd'] as $index => $id) {
            $attempts[] = $this->endedAttempt($id, (string) (4 - $index), ['capital' => [['lyon'], ['paris']]], Behaviour::interactive());
        }

        $table = DistractorAnalysis::of($attempts, $this->bank)[0];

        self::assertSame([['paris', 'Paris', true, 0, 0], ['lyon', 'Lyon', false, 1, 1], ['nice', 'Nice', false, 0, 0]], $this->rows($table));
        self::assertSame([], $table->toReview());
    }

    public function testVersionsFollowTheirNumber(): void
    {
        $this->bank->add(Samples::single()->withVersion(2));
        $attempts = [];

        foreach ([2, 1] as $version) {
            foreach (['a', 'b', 'c', 'd'] as $id) {
                $attempts[] = $this->endedAttempt($id.$version, '1', ['capital' => [['paris']]], version: $version);
            }
        }

        self::assertSame([1, 2], array_map(static fn (DistractorTable $table): int => $table->version, DistractorAnalysis::of($attempts, $this->bank)));
    }

    public function testAnIdentifierOfDigitsStaysAString(): void
    {
        $this->bank->add(new Question('7', 1, 'Is seven prime?', new TrueFalseInteraction(true)));
        $attempts = [];

        foreach (['a', 'b', 'c', 'd'] as $id) {
            $attempts[] = new Attempt($id, 'quiz', 'ana', $this->now, null, Behaviour::deferred(), 1, [new AttemptItem('7', 1, Decimal::fromInt(1))], null, $this->now, EndReason::Submitted);
        }

        $table = DistractorAnalysis::of($attempts, $this->bank)[0];

        self::assertSame('7', $table->question);
        self::assertSame(1, $table->upperOmitted);
        self::assertSame(1, $table->lowerOmitted);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function groupSizes(): iterable
    {
        yield 'four' => [4, 1];
        yield 'nine' => [9, 2];
        yield 'thirteen' => [13, 4];
        yield 'twenty-four' => [24, 6];
        yield 'fifty, half up' => [50, 14];
        yield 'eighty-seven' => [87, 23];
    }

    #[DataProvider('groupSizes')]
    public function testEachGroupIsTwentySevenPercentRoundedHalfUp(int $attempts, int $group): void
    {
        self::assertSame($group, DistractorAnalysis::groupSize($attempts));
    }

    public function testALostVersionIsReported(): void
    {
        $attempt = new Attempt('a', 'quiz', 'ana', $this->now, null, Behaviour::deferred(), 1, [new AttemptItem('capital', 9, Decimal::fromInt(1))]);

        $this->expectException(UnknownQuestion::class);
        DistractorAnalysis::of([$attempt], $this->bank);
    }

    /**
     * @param array<string, list<string|list<string>>> $tries the answers to each question, one per try
     */
    private function endedAttempt(string $id, string $essay, array $tries, ?Behaviour $behaviour = null, int $capitalPoints = 1, int $version = 1): Attempt
    {
        $points = ['capital' => $capitalPoints, 'primes' => 2, 'earth' => 1, 'pi' => 1, 'city' => 1];
        $items = [new AttemptItem('essay', 1, Decimal::fromInt(100), manual: new ManualMark(Decimal::of($essay), 'marker', $this->now))];

        foreach ($tries as $question => $answers) {
            $items[] = new AttemptItem($question, 'capital' === $question ? $version : 1, Decimal::fromInt($points[$question]), tries: array_map(fn (string|array $answer): ItemTry => new ItemTry(new Answer($answer), $this->now), $answers));
        }

        return new Attempt($id, 'quiz', 'person-'.$id, $this->now, null, $behaviour ?? Behaviour::deferred(), 3, $items, null, $this->now, EndReason::Submitted);
    }

    /**
     * @return list<array{string, string, bool, int, int}>
     */
    private function rows(DistractorTable $table): array
    {
        return array_map(static fn (ChoiceCount $count): array => [$count->choice, $count->text, $count->correct, $count->upper, $count->lower], $table->choices);
    }
}
