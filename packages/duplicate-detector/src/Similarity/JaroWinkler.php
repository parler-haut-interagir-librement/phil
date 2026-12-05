<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Similarity;

/**
 * The Jaro similarity of both values, in characters, raised by Winkler for a common prefix of up to four characters
 * when it is above 0.7: for names, where mistakes come late more often than early.
 */
final readonly class JaroWinkler implements SimilarityInterface
{
    public function compare(string $left, string $right): float
    {
        if ($left === $right) {
            return 1.0;
        }

        // Jaro gives the same either way round: the fuzz target `compare` checks it.
        $a = mb_str_split($left, 1, 'UTF-8');
        $b = mb_str_split($right, 1, 'UTF-8');
        $jaro = $this->jaro($a, $b);

        if ($jaro <= 0.7) {
            return $jaro;
        }

        $prefix = 0;
        $most = min(4, \count($a), \count($b));

        while ($prefix < $most && $a[$prefix] === $b[$prefix]) {
            ++$prefix;
        }

        return $jaro + $prefix * 0.1 * (1.0 - $jaro);
    }

    /**
     * @param list<string> $a
     * @param list<string> $b
     */
    private function jaro(array $a, array $b): float
    {
        $lengthA = \count($a);
        $lengthB = \count($b);
        // -1 for two single characters, which then never match: two different ones are 0, and the same value returned 1
        // before.
        $window = intdiv(max($lengthA, $lengthB), 2) - 1;
        $takenB = [];
        $matchedA = [];

        foreach ($a as $i => $character) {
            $last = min($i + $window, $lengthB - 1);

            for ($j = max(0, $i - $window); $j <= $last; ++$j) {
                if (!isset($takenB[$j]) && $b[$j] === $character) {
                    $takenB[$j] = $character;
                    $matchedA[] = $character;

                    break;
                }
            }
        }

        $matches = \count($matchedA);

        if (0 === $matches) {
            return 0.0;
        }

        ksort($takenB);
        $transposed = 0;
        $index = 0;

        foreach ($takenB as $character) {
            if ($character !== $matchedA[$index]) {
                ++$transposed;
            }

            ++$index;
        }

        return ($matches / $lengthA + $matches / $lengthB + ($matches - $transposed / 2) / $matches) / 3;
    }
}
