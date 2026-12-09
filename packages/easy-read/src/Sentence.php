<?php

declare(strict_types=1);

namespace Phil\EasyRead;

/**
 * One sentence of a document, or one line of a list: its text and its words.
 *
 * A word is a run of letters and digits, with the apostrophes and hyphens inside it: "l'école", "c'est-à-dire" and
 * "2026" are one word each.
 */
final readonly class Sentence
{
    /** @var list<string> */
    public array $words;

    public function __construct(
        public string $text,
    ) {
        preg_match_all("/[\\p{L}\\p{N}]+(?:['’-][\\p{L}\\p{N}]+)*/u", $text, $matches);
        $this->words = $matches[0];
    }

    /**
     * The sentence cut to its first characters for a finding: at most `$length` characters, "…" added when cut.
     */
    public function excerpt(int $length = Finding::MAX_EXCERPT): string
    {
        return Finding::cut($this->text, $length);
    }
}
