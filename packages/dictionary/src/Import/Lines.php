<?php

declare(strict_types=1);

namespace Phil\Dictionary\Import;

use Generator;
use Phil\Dictionary\Exception\InvalidLexicalData;
use SplFileObject;

/**
 * The lines of a file, read one at a time so that a dump of some gigabytes is never held in memory.
 *
 * @internal
 */
final class Lines
{
    /**
     * @return Generator<int, string>
     *
     * @throws InvalidLexicalData for a file that cannot be opened
     */
    public static function of(string $path): Generator
    {
        if (!is_file($path) || !is_readable($path)) {
            throw InvalidLexicalData::because(\sprintf('The file "%s" cannot be read.', $path));
        }
        $file = new SplFileObject($path);
        while (!$file->eof()) {
            yield $file->fgets();
        }
    }
}
