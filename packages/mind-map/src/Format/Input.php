<?php

declare(strict_types=1);

namespace Phil\MindMap\Format;

use Phil\MindMap\Exception\InvalidMindMap;

/**
 * The ceiling on what a reader takes in, checked before it parses anything.
 *
 * @internal
 */
final class Input
{
    /** Far above a map of `MindMap::MAX_TOPICS` topics, far below what exhausts a worker's memory. */
    public const int MAX_BYTES = 8 * 1024 * 1024;

    /**
     * @throws InvalidMindMap when the input is larger than the ceiling
     */
    public static function check(string $input): string
    {
        if (\strlen($input) > self::MAX_BYTES) {
            throw InvalidMindMap::because(\sprintf('a file read is at most %d bytes', self::MAX_BYTES));
        }

        return $input;
    }
}
