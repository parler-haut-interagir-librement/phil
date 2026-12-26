<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Reading;

use Phil\SearchQuery\ProblemKind;

/**
 * Texts between quotation marks: straight ones, and those keyboards and phones put in their place.
 *
 * @internal
 */
final readonly class Quotes
{
    public const string OPENING = '"“„«';

    public const string CLOSING = '”»';

    /** Spaces, and closing marks that close nothing. */
    public const string BETWEEN = '['.Plain::SPACE.self::CLOSING.']';

    /** Each opening mark and those that close it. */
    private const array PAIRS = ['"' => '"', '“' => '”"', '„' => '“”', '«' => '»'];

    private function __construct()
    {
    }

    /**
     * The text between two quotation marks, empty when nothing is; `null` when no quotation is here. A backslash before a
     * closing mark, or before another backslash, keeps it in the text.
     */
    public static function read(Cursor $cursor): ?string
    {
        $closing = self::closing($cursor);
        $match = null === $closing ? null : $cursor->take('.((?:[^\\\\'.$closing.']|\\\\.)*+)['.$closing.']');

        return null === $match ? null : Plain::composed(Plain::clean(Pattern::replace('~\\\\([\\\\'.$closing.'])~u', '$1', $match[1])));
    }

    /**
     * Passes a quotation mark that is never closed, and reports it: a forgotten mark costs only itself, and the filters
     * after it are still read.
     *
     * @param bool $excluded whether what follows is excluded: `-« solo` excludes the word past the space too, asking for it
     *                       would be the opposite of what was typed
     */
    public static function skipUnclosed(Cursor $cursor, bool $excluded): bool
    {
        $closing = self::closing($cursor);

        if (null === $closing || null !== $cursor->peek('.(?:[^\\\\'.$closing.']|\\\\.)*+['.$closing.']')) {
            return false;
        }

        $start = $cursor->position;
        $cursor->take('.');
        $cursor->report(ProblemKind::UnclosedQuote, $start);

        if ($excluded) {
            $cursor->take(self::BETWEEN.'+');
        }

        return true;
    }

    private static function closing(Cursor $cursor): ?string
    {
        return self::PAIRS[$cursor->peek('.')[0] ?? ''] ?? null;
    }
}
