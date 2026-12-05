<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Similarity;

/**
 * The share of the three-character sequences both values have, among all those either has (Jaccard), each value padded
 * with two spaces before and one after: for longer values where words move or letters are missing.
 */
final readonly class Trigram implements SimilarityInterface
{
    public function compare(string $left, string $right): float
    {
        if ($left === $right) {
            return 1.0;
        }

        $a = $this->trigrams($left);
        $b = $this->trigrams($right);

        return \count(array_intersect_key($a, $b)) / \count($a + $b);
    }

    /**
     * @return array<array-key, string>
     */
    private function trigrams(string $value): array
    {
        $characters = mb_str_split('  '.$value.' ', 1, 'UTF-8');
        $trigrams = [];
        $last = \count($characters) - 2;

        for ($index = 0; $index < $last; ++$index) {
            $trigram = $characters[$index].$characters[$index + 1].$characters[$index + 2];
            $trigrams[$trigram] = $trigram;
        }

        return $trigrams;
    }
}
