<?php

declare(strict_types=1);

namespace Phil\Assessment\Grading;

use Phil\Assessment\Score\Decimal;

/**
 * The facility and the discrimination of each version of a question, read from marked attempts and changing nothing.
 * The discrimination compares the 27 % of attempts with the highest totals to the 27 % with the lowest, ties ordered by
 * the attempt's identifier so that the same attempts always give the same figures. Answers waiting for a person count
 * in neither.
 */
final class ItemStatistics
{
    public const int MINIMUM_ATTEMPTS = 4;

    private function __construct()
    {
    }

    /**
     * @param array<AttemptResult> $results
     *
     * @return list<QuestionStatistics> by question and version, in the order of their identifiers
     */
    public static function of(array $results): array
    {
        usort($results, static fn (AttemptResult $a, AttemptResult $b): int => [$b->total->millionths, $a->attempt] <=> [$a->total->millionths, $b->attempt]);
        $shares = [];

        foreach ($results as $result) {
            foreach ($result->items as $item) {
                if (null !== $item->mark && !$item->maximum->isZero()) {
                    $shares[$item->question."\0".$item->version][] = $item->mark->ratio($item->maximum)->max(Decimal::zero());
                }
            }
        }

        ksort($shares, \SORT_STRING);
        $statistics = [];

        foreach ($shares as $key => $ranked) {
            [$question, $version] = explode("\0", $key);
            $statistics[] = new QuestionStatistics($question, (int) $version, \count($ranked), self::mean($ranked)->round(4), self::discrimination($ranked));
        }

        return $statistics;
    }

    /**
     * @param non-empty-list<Decimal> $ranked from the highest total to the lowest
     */
    private static function discrimination(array $ranked): ?Decimal
    {
        $count = \count($ranked);

        if ($count < self::MINIMUM_ATTEMPTS) {
            return null;
        }

        $group = DistractorAnalysis::groupSize($count);
        $upper = Decimal::zero();
        $lower = Decimal::zero();

        for ($index = 0; $index < $group; ++$index) {
            $upper = $upper->plus($ranked[$index]);
            $lower = $lower->plus($ranked[$count - 1 - $index]);
        }

        return $upper->minus($lower)->dividedBy($group)->round(4);
    }

    /**
     * @param non-empty-list<Decimal> $values
     */
    private static function mean(array $values): Decimal
    {
        $sum = Decimal::zero();

        foreach ($values as $value) {
            $sum = $sum->plus($value);
        }

        return $sum->dividedBy(\count($values));
    }
}
