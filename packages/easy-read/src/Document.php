<?php

declare(strict_types=1);

namespace Phil\EasyRead;

/**
 * A text read as the rules read it: paragraphs, separated by a blank line, made of sentences.
 *
 * A sentence ends with ".", "!", "?" or "…", a closing quote or bracket allowed after it, before a space; each line of a
 * paragraph is read on its own, as an easy-read text puts one idea, or one item of a list, per line. The cut is a
 * heuristic: an abbreviation such as "M." ends a sentence too, which errs on the side of shorter sentences. The text is
 * valid UTF-8, as Text::body() gives it: a line that is not gives no sentence.
 */
final readonly class Document
{
    /**
     * @param list<list<Sentence>> $paragraphs
     */
    private function __construct(
        public array $paragraphs,
    ) {
    }

    public static function parse(string $text): self
    {
        $paragraphs = [];

        foreach (self::split('/\n[ \t]*\n\s*/', str_replace(["\r\n", "\r"], "\n", $text)) as $block) {
            $sentences = [];

            foreach (explode("\n", $block) as $line) {
                foreach (self::split('/(?<=[.!?…]|[.!?…][»”’")\]])\s+/u', $line) as $piece) {
                    $piece = trim($piece);

                    if ('' !== $piece) {
                        $sentences[] = new Sentence($piece);
                    }
                }
            }

            if ([] !== $sentences) {
                $paragraphs[] = $sentences;
            }
        }

        return new self($paragraphs);
    }

    /**
     * The pieces of the text between the matches of the pattern; none when the text is not valid UTF-8.
     *
     * @return list<string>
     */
    private static function split(string $pattern, string $text): array
    {
        $pieces = preg_split($pattern, $text);

        return false === $pieces ? [] : $pieces;
    }

    /**
     * Every sentence with its place: the number of its paragraph and its number within it, both from 1.
     *
     * @return iterable<array{int, int, Sentence}>
     */
    public function sentences(): iterable
    {
        foreach ($this->paragraphs as $p => $sentences) {
            foreach ($sentences as $s => $sentence) {
                yield [$p + 1, $s + 1, $sentence];
            }
        }
    }

    public function countSentences(): int
    {
        return array_sum(array_map(count(...), $this->paragraphs));
    }

    public function countWords(): int
    {
        $words = 0;

        foreach ($this->sentences() as [, , $sentence]) {
            $words += \count($sentence->words);
        }

        return $words;
    }
}
