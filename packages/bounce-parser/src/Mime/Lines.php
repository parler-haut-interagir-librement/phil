<?php

declare(strict_types=1);

namespace Phil\BounceParser\Mime;

use Generator;

/**
 * The lines of a text, ended by LF or CRLF, cut one at a time: all of them in an array would take many times the memory
 * of the text.
 *
 * @internal
 */
final class Lines
{
    /**
     * @return Generator<int, string>
     */
    public static function of(string $text): Generator
    {
        $start = 0;

        while (false !== $end = strpos($text, "\n", $start)) {
            $line = substr($text, $start, $end - $start);
            $start = $end + 1;

            yield str_ends_with($line, "\r") ? substr($line, 0, -1) : $line;
        }

        yield substr($text, $start);
    }
}
