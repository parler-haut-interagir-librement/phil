<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Domain\Service;

use Normalizer;
use Phil\LiveStreamBundle\Domain\Exception\InvalidQuestion;

/**
 * Scores how close two questions are by their words in any order: each text in lowercase without accents, cut into
 * words, the words sorted and joined, then the two strings compared by their longest common subsequence — the token
 * sort ratio of fuzzy matching. The same words in another order score 100 even when the order changes the meaning,
 * which is why a pair is only ever proposed to the moderator, never merged by itself.
 */
final readonly class SimilarQuestions
{
    public const int DEFAULT_THRESHOLD = 90;

    /**
     * @param int $threshold the score from which two questions are proposed together, 50 to 100
     */
    public function __construct(public int $threshold = self::DEFAULT_THRESHOLD)
    {
        if ($threshold < 50 || $threshold > 100) {
            throw InvalidQuestion::because('The similarity threshold is 50 to 100.');
        }
    }

    /**
     * 0 to 100; 0 when either text has no word.
     */
    public function score(string $first, string $second): int
    {
        $left = $this->sortedWords($first);
        $right = $this->sortedWords($second);
        $length = \count($left) + \count($right);

        if (0 === $length) {
            return 0;
        }

        return (int) round(200 * $this->longestCommonSubsequence($left, $right) / $length);
    }

    public function areSimilar(string $first, string $second): bool
    {
        return $this->score($first, $second) >= $this->threshold;
    }

    /**
     * The characters of the sorted words joined by spaces.
     *
     * @return list<string>
     */
    private function sortedWords(string $text): array
    {
        $decomposed = (string) Normalizer::normalize(mb_strtolower($text), Normalizer::FORM_KD);
        preg_match_all('/[\p{L}\p{N}]+/u', (string) preg_replace('/\p{Mn}+/u', '', $decomposed), $matches);
        $words = $matches[0];
        sort($words, \SORT_STRING);

        return mb_str_split(implode(' ', $words));
    }

    /**
     * @param list<string> $left
     * @param list<string> $right
     */
    private function longestCommonSubsequence(array $left, array $right): int
    {
        $previous = [0, ...array_map(static fn (): int => 0, $right)];

        foreach ($left as $character) {
            $current = [0];

            foreach ($right as $index => $other) {
                $current[] = $character === $other
                    ? $previous[$index] + 1
                    : max($previous[$index + 1], $current[$index]);
            }

            $previous = $current;
        }

        return $previous[\count($right)];
    }
}
