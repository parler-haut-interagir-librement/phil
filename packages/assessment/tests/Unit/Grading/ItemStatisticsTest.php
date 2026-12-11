<?php

declare(strict_types=1);

namespace Phil\Assessment\Tests\Unit\Grading;

use Phil\Assessment\Grading\AttemptResult;
use Phil\Assessment\Grading\ItemResult;
use Phil\Assessment\Grading\ItemStatistics;
use Phil\Assessment\Grading\QuestionStatistics;
use Phil\Assessment\Score\Decimal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ItemStatistics::class)]
#[CoversClass(QuestionStatistics::class)]
final class ItemStatisticsTest extends TestCase
{
    public function testFacilityAndDiscriminationOfEachVersion(): void
    {
        // Ten attempts: "q" right for the five best, wrong for the others; "r" right for all; "s" right for the weakest.
        $results = [];

        foreach (range(0, 9) as $index) {
            $strong = $index < 5;
            $results[] = $this->attemptResult('t'.$index, (string) (10 - $index), [
                ['q', 1, $strong ? '1' : '0', '1'],
                ['r', 2, '2', '2'],
                ['s', 1, $strong ? '0' : '1', '1'],
            ]);
        }

        $statistics = ItemStatistics::of($results);

        self::assertSame(['q', 'r', 's'], array_map(static fn (QuestionStatistics $statistic): string => $statistic->question, $statistics));
        self::assertSame([1, 2, 1], array_map(static fn (QuestionStatistics $statistic): int => $statistic->version, $statistics));
        self::assertSame([10, 10, 10], array_map(static fn (QuestionStatistics $statistic): int => $statistic->attempts, $statistics));
        self::assertSame(['0.5', '1', '0.5'], array_map(static fn (QuestionStatistics $statistic): string => $statistic->facility->toString(), $statistics));
        self::assertSame(['1', '0', '-1'], array_map(static fn (QuestionStatistics $statistic): ?string => $statistic->discrimination?->toString(), $statistics));
        self::assertFalse($statistics[0]->distinguishesPoorly());
        self::assertTrue($statistics[1]->distinguishesPoorly());
        self::assertTrue($statistics[2]->distinguishesPoorly());
        self::assertFalse($statistics[1]->distinguishesPoorly(Decimal::zero()));
    }

    public function testTheGroupsAreTwentySevenPercentAndTiesFollowTheIdentifier(): void
    {
        // Seven attempts, equal totals: groups of 2, the first two identifiers above, the last two below.
        $results = [];

        foreach (['g', 'a', 'f', 'b', 'e', 'c', 'd'] as $id) {
            $results[] = $this->attemptResult($id, '1', [['q', 1, \in_array($id, ['a', 'b'], true) ? '1' : '0', '1']]);
        }

        $statistics = ItemStatistics::of($results)[0];

        self::assertSame('0.2857', $statistics->facility->toString());
        self::assertSame('1', $statistics->discrimination?->toString());
    }

    public function testTheLowerGroupEndsWithTheWeakestAttempt(): void
    {
        // Four attempts, groups of 1: only the weakest is right.
        $results = [];

        foreach (['a', 'b', 'c', 'd'] as $rank => $id) {
            $results[] = $this->attemptResult($id, (string) (4 - $rank), [['q', 1, 'd' === $id ? '1' : '0', '1']]);
        }

        self::assertSame('-1', ItemStatistics::of($results)[0]->discrimination?->toString());
    }

    public function testTheDiscriminationIsRoundedToFourPlaces(): void
    {
        // Ten attempts, groups of 3: only the strongest is right.
        $results = [];

        foreach (range(0, 9) as $index) {
            $results[] = $this->attemptResult('t'.$index, (string) (10 - $index), [['q', 1, 0 === $index ? '1' : '0', '1']]);
        }

        self::assertSame('0.3333', ItemStatistics::of($results)[0]->discrimination?->toString());
    }

    public function testTheQuestionsComeInTheOrderOfTheirIdentifiers(): void
    {
        $results = [$this->attemptResult('a', '2', [['z', 1, '1', '1'], ['m', 2, '1', '1'], ['m', 1, '1', '1']])];

        self::assertSame(['m1', 'm2', 'z1'], array_map(static fn (QuestionStatistics $statistic): string => $statistic->question.$statistic->version, ItemStatistics::of($results)));
    }

    public function testBelowFourAttemptsTheDiscriminationIsUnknown(): void
    {
        $results = [$this->attemptResult('a', '1', [['q', 1, '1', '1']]), $this->attemptResult('b', '0', [['q', 1, '0', '1']]), $this->attemptResult('c', '0', [['q', 1, '0', '1']])];
        $statistics = ItemStatistics::of($results)[0];

        self::assertNull($statistics->discrimination);
        self::assertFalse($statistics->distinguishesPoorly());
        self::assertSame('0.3333', $statistics->facility->toString());
        self::assertNotNull(ItemStatistics::of([...$results, $this->attemptResult('d', '0', [['q', 1, '0', '1']])])[0]->discrimination);
    }

    public function testPendingAnswersAndNegativeMarksAreHandled(): void
    {
        $results = [
            $this->attemptResult('a', '1', [['q', 1, null, '1'], ['p', 1, '-6', '3']]),
            $this->attemptResult('b', '1', [['q', 1, '1', '1'], ['p', 1, '3', '3']]),
        ];
        $statistics = ItemStatistics::of($results);

        self::assertSame('p', $statistics[0]->question);
        self::assertSame('0.5', $statistics[0]->facility->toString());
        self::assertSame(1, $statistics[1]->attempts);
        self::assertSame([], ItemStatistics::of([]));
    }

    /**
     * @param list<array{string, int, ?string, string}> $items question, version, mark, maximum
     */
    private function attemptResult(string $attempt, string $total, array $items): AttemptResult
    {
        return new AttemptResult($attempt, array_map(
            static fn (array $item, int $position): ItemResult => new ItemResult($position, $item[0], $item[1], null === $item[2] ? null : Decimal::of($item[2]), Decimal::of($item[3]), [], true),
            $items,
            array_keys($items),
        ), Decimal::of($total), Decimal::of('10'), false, null, null);
    }
}
