<?php

declare(strict_types=1);

namespace Phil\ZipReader;

use Phil\ZipReader\Exception\ArchiveProblem;
use Phil\ZipReader\Exception\ArchiveRefused;
use Phil\ZipReader\Exception\InvalidLimits;

/**
 * Counts the values of the JSON files of one archive before they are decoded: once in memory, a small array takes up to a
 * hundred times its bytes. Keep one counter for the whole archive.
 */
final class JsonValues
{
    private int $count = 0;

    /**
     * @throws InvalidLimits when the limit is below 1
     */
    public function __construct(
        private readonly int $limit,
    ) {
        if ($limit < 1) {
            throw new InvalidLimits('The limit of JSON values is 1 or more.');
        }
    }

    /**
     * Adds a text to the count. The count is exact enough to bound the memory, never below the values of a valid JSON; it
     * does not check that the text is valid.
     *
     * @throws ArchiveRefused when the texts given so far hold more values than the limit
     */
    public function add(string $json): void
    {
        // Without its escapes, a text ends at the first quote: a pattern that skipped them would reach the limits of PCRE.
        $signs = preg_replace('/"[^"]*+"/', '', str_replace(['\\\\', '\\"'], '', $json)) ?? $json;
        // Each value but the first of a list or an object follows a comma; the first one is counted with its bracket.
        $this->count += 1 + substr_count($signs, ',') + substr_count($signs, '[') + substr_count($signs, '{');

        if ($this->count > $this->limit) {
            throw new ArchiveRefused(ArchiveProblem::TooManyJsonValues, limit: $this->limit);
        }
    }
}
