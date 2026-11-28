<?php

declare(strict_types=1);

namespace Phil\PeerReview\Grading;

use Phil\ProposalReview\Criterion;
use Phil\ProposalReview\Score;

/**
 * How far two sets of scores are, from 0 (the same) to 1 (opposite ends of every scale): the weighted mean, over the
 * criteria, of the gap between the two scores brought to 0–1 on the criterion's own scale.
 */
final class Distance
{
    /**
     * @param non-empty-list<Criterion> $rubric
     * @param list<Score>               $scores    checked against the rubric
     * @param array<string, float>      $reference the reference brought to 0–1, by criterion
     */
    public static function toReference(array $rubric, array $scores, array $reference): float
    {
        $total = 0.0;
        $weights = 0;

        foreach ($rubric as $criterion) {
            $score = array_find($scores, static fn (Score $score): bool => $score->criterion === $criterion->id);

            if (null === $score || !\array_key_exists($criterion->id, $reference)) {
                continue;
            }

            $total += $criterion->weight * abs($criterion->normalize($score->value) - $reference[$criterion->id]);
            $weights += $criterion->weight;
        }

        return 0 === $weights ? 0.0 : $total / $weights;
    }

    /**
     * Scores brought to 0–1 on the scale of their criterion, by criterion.
     *
     * @param non-empty-list<Criterion> $rubric
     * @param list<Score>               $scores
     *
     * @return array<string, float>
     */
    public static function normalized(array $rubric, array $scores): array
    {
        $normalized = [];

        foreach ($rubric as $criterion) {
            $score = array_find($scores, static fn (Score $score): bool => $score->criterion === $criterion->id);

            if (null !== $score) {
                $normalized[$criterion->id] = $criterion->normalize($score->value);
            }
        }

        return $normalized;
    }
}
