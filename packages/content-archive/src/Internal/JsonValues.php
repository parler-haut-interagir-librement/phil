<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Internal;

use Phil\ContentArchive\Exception\InvalidArchive;

/**
 * Counts the values of every JSON file of one archive before they are decoded: once in memory, a small array takes a
 * hundred times its bytes, and all of them stay there together.
 *
 * @internal
 */
final class JsonValues
{
    private int $count = 0;

    public function __construct(
        private readonly int $limit,
    ) {
    }

    /**
     * @throws InvalidArchive when the archive holds more values than its limit
     */
    public function take(string $json): void
    {
        // Without its escapes, a text ends at the first quote: a pattern that skipped them would reach the limits of PCRE.
        $signs = preg_replace('/"[^"]*+"/', '', str_replace(['\\\\', '\\"'], '', $json)) ?? $json;
        $this->count += substr_count($signs, '[') + substr_count($signs, '{') + substr_count($signs, ',');

        if ($this->count > $this->limit) {
            throw InvalidArchive::because(\sprintf('The JSON of the archive holds more than %d values.', $this->limit));
        }
    }
}
