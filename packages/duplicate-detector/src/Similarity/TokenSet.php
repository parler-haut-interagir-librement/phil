<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Similarity;

/**
 * The share of the words both values have, among all those either has (Jaccard), words split at white space and
 * counted once: for titles and organization names whose words come in another order.
 */
final readonly class TokenSet implements SimilarityInterface
{
    public function compare(string $left, string $right): float
    {
        if ($left === $right) {
            return 1.0;
        }

        $a = $this->words($left);
        $b = $this->words($right);
        $union = \count($a + $b);

        return 0 === $union ? 1.0 : \count(array_intersect_key($a, $b)) / $union;
    }

    /**
     * @return array<array-key, string>
     */
    private function words(string $value): array
    {
        $words = [];
        $split = preg_split('/\s+/u', $value, -1, \PREG_SPLIT_NO_EMPTY);

        foreach (false === $split ? [] : $split as $word) {
            $words[$word] = $word;
        }

        return $words;
    }
}
