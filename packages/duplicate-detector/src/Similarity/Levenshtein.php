<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Similarity;

/**
 * One minus the edit distance between both values, in characters, divided by the length of the longer: for typing
 * mistakes in short values.
 */
final readonly class Levenshtein implements SimilarityInterface
{
    public function compare(string $left, string $right): float
    {
        if ($left === $right) {
            return 1.0;
        }

        $a = mb_str_split($left, 1, 'UTF-8');
        $b = mb_str_split($right, 1, 'UTF-8');
        $longer = max(\count($a), \count($b));

        return 1.0 - $this->distance($a, $b) / $longer;
    }

    /**
     * @param list<string> $a
     * @param list<string> $b
     */
    private function distance(array $a, array $b): int
    {
        $previous = range(0, \count($b));

        foreach ($a as $i => $character) {
            $current = [$i + 1];

            foreach ($b as $j => $other) {
                $current[] = min(
                    $previous[$j + 1] + 1,
                    $current[$j] + 1,
                    $previous[$j] + ($character === $other ? 0 : 1),
                );
            }

            $previous = $current;
        }

        return $previous[\count($b)];
    }
}
