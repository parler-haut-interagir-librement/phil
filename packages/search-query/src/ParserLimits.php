<?php

declare(strict_types=1);

namespace Phil\SearchQuery;

use Phil\SearchQuery\Exception\InvalidLimits;

/**
 * The bounds of a typed text. What is past one of them is left out, and a problem says so: the work asked of the search
 * engine is bounded by these numbers, never by the text.
 */
final readonly class ParserLimits
{
    public const int MAX_CHARACTERS = 2_000;

    public const int MAX_CLAUSES = 100;

    public const int MAX_VALUES = 100;

    public const int MAX_VALUE_CHARACTERS = 500;

    /** The problems of a query, whatever its other limits. */
    public const int PROBLEMS = 20;

    /** The unknown names of a text compared with those of the fields, to suggest one. */
    public const int SUGGESTIONS = 5;

    /**
     * @param int $characters      the characters read of a text
     * @param int $clauses         the words, phrases, filters and labels of a query, together
     * @param int $values          the values of one filter
     * @param int $valueCharacters the characters of a word, a phrase or a value
     */
    public function __construct(
        public int $characters = 500,
        public int $clauses = 20,
        public int $values = 20,
        public int $valueCharacters = 100,
    ) {
        $this->check('The characters of a text', $characters, self::MAX_CHARACTERS);
        $this->check('The clauses of a query', $clauses, self::MAX_CLAUSES);
        $this->check('The values of a filter', $values, self::MAX_VALUES);
        $this->check('The characters of a value', $valueCharacters, self::MAX_VALUE_CHARACTERS);
    }

    private function check(string $what, int $value, int $max): void
    {
        if ($value < 1 || $value > $max) {
            throw InvalidLimits::outOfRange($what, $value, $max);
        }
    }
}
