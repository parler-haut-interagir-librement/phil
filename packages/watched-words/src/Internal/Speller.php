<?php

declare(strict_types=1);

namespace Phil\WatchedWords\Internal;

/**
 * Reads the words a text spells out one letter at a time: `b a d`, `b.a.d`.
 *
 * A run of lone letters gives the word they make together and, where the separator changes, the word of each stretch
 * that keeps one: `b a d  d o g` gives `baddog`, `bad` and `dog`. A letter that is a word of its own in English or in
 * French may precede or follow a spelled word, so each is read without it as well: `a b a d` gives `bad`. No other part
 * of a run is read, so that `c l a s s` does not give `ass`.
 *
 * Each letter of the text is read in a few words at most: the cost grows with the length of the text only.
 *
 * @internal
 */
final readonly class Speller
{
    private const int FEWEST_LETTERS = 3;

    private const array ONE_LETTER_WORDS = ['a', 'i', 'o', 'y'];

    public function __construct(
        private Folder $folder,
    ) {
    }

    /**
     * @return list<TextWord>|null null when the expression engine gave up on the text
     */
    public function words(string $text): ?array
    {
        $letters = Folder::loneLetters($text);

        if (null === $letters) {
            return null;
        }

        $words = [];

        foreach ($this->runs($letters) as [$first, $last]) {
            foreach ($this->stretches($letters, $first, $last) as [$from, $to]) {
                foreach ($this->trimmed($letters, $from, $to, $from > $first, $to < $last) as [$start, $end]) {
                    $words[] = $this->word($letters, $start, $end);
                }
            }
        }

        return array_values(array_filter($words));
    }

    /**
     * The letters that follow one another with nothing but spaces and dots between them: the first and the last of each
     * run.
     *
     * @param list<array{string, int, string}> $letters
     *
     * @return list<array{int, int}>
     */
    private function runs(array $letters): array
    {
        $runs = [];
        $first = 0;

        foreach ($letters as $index => [$letter, $offset, $separator]) {
            $next = $letters[$index + 1][1] ?? null;

            if ('' === $separator || $offset + \strlen($letter) + \strlen($separator) !== $next) {
                $runs[] = [$first, $index];
                $first = $index + 1;
            }
        }

        return $runs;
    }

    /**
     * The whole run, then, when its separator changes, each stretch that keeps one.
     *
     * @param list<array{string, int, string}> $letters
     *
     * @return list<array{int, int}>
     */
    private function stretches(array $letters, int $first, int $last): array
    {
        $stretches = [];
        $start = $first;

        for ($index = $first + 1; $index < $last; ++$index) {
            if ($letters[$index][2] !== $letters[$index - 1][2]) {
                $stretches[] = [$start, $index];
                $start = $index;
            }
        }

        return [] === $stretches ? [[$first, $last]] : [[$first, $last], ...$stretches, [$start, $last]];
    }

    /**
     * A stretch, and what is left of it without the letter at either end, when that letter may stand apart: a one-letter
     * word, or the letter where the separator changes, which belongs to one side or the other.
     *
     * @param list<array{string, int, string}> $letters
     *
     * @return list<array{int, int}>
     */
    private function trimmed(array $letters, int $first, int $last, bool $changesBefore, bool $changesAfter): array
    {
        $starts = $changesBefore || $this->isWord($letters[$first][0]) ? [$first, $first + 1] : [$first];
        $ends = $changesAfter || $this->isWord($letters[$last][0]) ? [$last, $last - 1] : [$last];
        $kept = [];

        foreach ($starts as $start) {
            foreach ($ends as $end) {
                if ($end - $start + 1 >= self::FEWEST_LETTERS) {
                    $kept[] = [$start, $end];
                }
            }
        }

        return $kept;
    }

    private function isWord(string $letter): bool
    {
        return \in_array($this->folder->fold($letter), self::ONE_LETTER_WORDS, true);
    }

    /**
     * @param list<array{string, int, string}> $letters
     *
     * @return ?TextWord null when none is a letter: `4 5 5` is a row of numbers, not a word in leetspeak
     */
    private function word(array $letters, int $first, int $last): ?TextWord
    {
        $word = implode('', array_column(\array_slice($letters, $first, $last - $first + 1), 0));

        if (1 !== preg_match('/\p{L}/u', $word)) {
            return null;
        }

        $offset = $letters[$first][1];
        $length = $letters[$last][1] + \strlen($letters[$last][0]) - $offset;
        $folded = Folder::elements($this->folder->fold($word), $this->folder->collapses());
        $raw = Folder::elements(Folder::raw($word), false);

        return new TextWord($offset, $length, $folded, Folder::key($folded), $raw, Folder::key($raw));
    }
}
