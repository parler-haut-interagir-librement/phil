<?php

declare(strict_types=1);

namespace Phil\WatchedWords;

/**
 * The tricks the scanner sees through when it compares words, besides case, accents and compatibility forms, which it
 * always folds. The text and the patterns are folded the same way.
 */
final readonly class Evasion
{
    public function __construct(
        /** Digits and symbols written for letters: `0` for o, `1` and `!` for i, `3` for e, `4` and `@` for a, `5` and `$` for s, `7` for t. */
        public bool $leetspeak = true,
        /** Letters repeated to stretch a word: `baaad` reads as `bad`, while `cool` still needs two o. */
        public bool $repeats = true,
        /** Cyrillic and Greek letters that look like Latin ones: Cyrillic `а` reads as `a`. */
        public bool $lookalikes = true,
        /** Words spelled out one letter at a time: `f u c k` and `f.u.c.k` read as one word. Off by default: initials such as `J. A. P.` read the same way. */
        public bool $spacedLetters = false,
    ) {
    }

    /**
     * Every trick seen through but the spaced letters, which are asked for on their own: the default.
     */
    public static function all(): self
    {
        return new self();
    }

    /**
     * Only case, accents and compatibility forms folded.
     */
    public static function none(): self
    {
        return new self(false, false, false);
    }
}
