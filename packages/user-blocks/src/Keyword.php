<?php

declare(strict_types=1);

namespace Phil\UserBlocks;

use Phil\UserBlocks\Exception\InvalidUserBlock;

/**
 * A word or phrase a keyword filter looks for, without regard to case: 1 to 64 characters of printable UTF-8, its
 * runs of white space read as one space, matching any run of white space. A whole word matches only between characters that are not letters, digits
 * or `_`: `cat` then matches "a cat" but not "category".
 */
final readonly class Keyword
{
    public const int MAX_LENGTH = 64;

    public string $text;

    public function __construct(
        string $text,
        public bool $wholeWord = true,
    ) {
        // Null when the text is not UTF-8: refused below as empty.
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        if ('' === $text || mb_strlen($text, 'UTF-8') > self::MAX_LENGTH || 1 === preg_match('/\p{C}/u', $text)) {
            throw InvalidUserBlock::because(\sprintf('A keyword is 1 to %d characters of printable UTF-8.', self::MAX_LENGTH));
        }

        $this->text = $text;
    }

    /**
     * The keyword as a fragment of a regular expression, for the `u` and `i` flags.
     */
    public function pattern(): string
    {
        $pattern = implode('\s+', array_map(static fn (string $word): string => preg_quote($word, '/'), explode(' ', $this->text)));

        return $this->wholeWord ? '(?<![\p{L}\p{N}_])'.$pattern.'(?![\p{L}\p{N}_])' : $pattern;
    }
}
