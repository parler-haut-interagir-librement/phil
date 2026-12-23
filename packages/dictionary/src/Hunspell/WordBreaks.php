<?php

declare(strict_types=1);

namespace Phil\Dictionary\Hunspell;

/**
 * Where a dictionary cuts a word in parts checked one by one: its BREAK table, or each hyphen when it has none.
 *
 * @internal
 */
final readonly class WordBreaks
{
    /**
     * What Hunspell cuts at without a BREAK table.
     */
    private const array DEFAULT_BREAKS = ['-', '^-', '-$'];

    /**
     * Null when nothing cuts a word.
     */
    private ?string $pattern;

    /**
     * @param list<string>|null $breaks the texts of the BREAK table, null without one
     */
    public function __construct(?array $breaks)
    {
        $patterns = [];
        foreach ($breaks ?? self::DEFAULT_BREAKS as $break) {
            $text = preg_quote(trim($break, '^$'), '/');
            if ('' !== $text) {
                // A cut leaves something on each side, save at the edge its `^` or its `$` ties it to.
                $patterns[] = (str_starts_with($break, '^') ? '^' : '(?<=.)').$text.(str_ends_with($break, '$') ? '$' : '(?=.)');
            }
        }

        $this->pattern = [] === $patterns ? null : '/('.implode('|', $patterns).')/Dsu';
    }

    /**
     * @return non-empty-list<string> a part, what cuts it from the next, and so on
     */
    public function partsOf(string $word): array
    {
        $parts = null === $this->pattern ? false : preg_split($this->pattern, $word, -1, \PREG_SPLIT_DELIM_CAPTURE);

        return false === $parts || [] === $parts ? [$word] : $parts;
    }
}
