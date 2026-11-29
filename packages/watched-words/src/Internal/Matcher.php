<?php

declare(strict_types=1);

namespace Phil\WatchedWords\Internal;

use Generator;

/**
 * Finds compiled word patterns in the words of a text. A pattern whose first word has no star is looked up by that
 * word's letters; the others are tried on every word whose letters hold each run of their first word.
 *
 * @internal
 */
final readonly class Matcher
{
    /** @var array<string, list<int>> */
    private array $byKey;

    /** @var list<array{int, list<string>}> the patterns whose first word has a star, with the runs of letters of that word */
    private array $starred;

    /**
     * @param array<int, list<PatternWord>> $patterns phrases by their index in the caller's list
     */
    public function __construct(
        private array $patterns,
        private bool $raw,
    ) {
        $byKey = [];
        $starred = [];

        foreach ($patterns as $index => $words) {
            $key = $words[0]->key;

            if (null === $key) {
                $starred[] = [$index, $words[0]->fragments];
            } else {
                $byKey[$key][] = $index;
            }
        }

        $this->byKey = $byKey;
        $this->starred = $starred;
    }

    /**
     * Each match, in the order of the words and then of the patterns: the pattern's index, its first word and its last.
     * The candidates of a word are worked out once per text, however often the word recurs.
     *
     * @param list<TextWord> $words
     *
     * @return Generator<int, array{int, int, int}>
     */
    public function find(array $words): Generator
    {
        $count = \count($words);
        /** @var array<string, list<int>> $known the candidates of each word already seen in this text */
        $known = [];

        foreach ($words as $position => $word) {
            $key = $this->raw ? $word->rawKey : $word->foldedKey;
            $known[$key] ??= $this->candidates($key);

            foreach ($known[$key] as $index) {
                $last = $position + \count($this->patterns[$index]) - 1;

                if ($last < $count && $this->matchesAt($this->patterns[$index], $words, $position)) {
                    yield [$index, $position, $last];
                }
            }
        }
    }

    /**
     * The patterns that may start at a word of these letters, in their order.
     *
     * @return list<int>
     */
    private function candidates(string $key): array
    {
        $candidates = $this->byKey[$key] ?? [];

        foreach ($this->starred as [$index, $fragments]) {
            foreach ($fragments as $fragment) {
                if (!str_contains($key, $fragment)) {
                    continue 2;
                }
            }

            $candidates[] = $index;
        }

        sort($candidates);

        return $candidates;
    }

    /**
     * @param list<PatternWord> $phrase
     * @param list<TextWord>    $words
     */
    private function matchesAt(array $phrase, array $words, int $position): bool
    {
        foreach ($phrase as $offset => $patternWord) {
            $word = $words[$position + $offset];

            if (!$patternWord->matches($this->raw ? $word->raw : $word->folded)) {
                return false;
            }
        }

        return true;
    }
}
