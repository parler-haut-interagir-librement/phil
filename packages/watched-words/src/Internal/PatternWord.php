<?php

declare(strict_types=1);

namespace Phil\WatchedWords\Internal;

/**
 * One word of a compiled pattern: its letters with the least number of times each must repeat, `*` as a star.
 *
 * @internal
 */
final readonly class PatternWord
{
    /** The letters in a row, when the word has no star: the key a text word is looked up by. */
    public ?string $key;

    /** @var list<string> the runs of letters between stars, each of which a matching text word contains */
    public array $fragments;

    /**
     * @param list<array{string, int}> $elements
     */
    public function __construct(
        public array $elements,
    ) {
        $fragments = [];
        $current = '';
        $starred = false;

        foreach ($elements as [$char]) {
            if (Folder::STAR === $char) {
                $starred = true;
                $fragments[] = $current;
                $current = '';

                continue;
            }

            $current .= $char;
        }

        $fragments[] = $current;
        $this->fragments = array_values(array_filter($fragments, static fn (string $fragment): bool => '' !== $fragment));
        $this->key = $starred ? null : $current;
    }

    /**
     * Whether a text word matches: each letter of the pattern meets the same letter repeated at least as often, and
     * each star takes any number of the text word's letters, none included.
     *
     * @param list<array{string, int}> $text
     */
    public function matches(array $text): bool
    {
        $pattern = $this->elements;
        $patternCount = \count($pattern);
        $textCount = \count($text);
        $p = 0;
        $t = 0;
        // Where the pattern goes on after the last star met, and the text word's letter that star has taken up to.
        $afterStar = null;
        $resume = $t;

        while ($t < $textCount) {
            if ($p < $patternCount && Folder::STAR === $pattern[$p][0]) {
                $afterStar = ++$p;
                $resume = $t;
            } elseif ($p < $patternCount && $pattern[$p][0] === $text[$t][0] && $text[$t][1] >= $pattern[$p][1]) {
                ++$p;
                ++$t;
            } elseif (null !== $afterStar) {
                $p = $afterStar;
                $t = ++$resume;
            } else {
                return false;
            }
        }

        while ($p < $patternCount && Folder::STAR === $pattern[$p][0]) {
            ++$p;
        }

        return $p === $patternCount;
    }
}
