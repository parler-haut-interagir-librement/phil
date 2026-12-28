<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Infrastructure\Http;

use Phil\TranslationUi\Application\TextMarks;

/**
 * Removes the marks of an answer written piece by piece, as the handler of an output buffer. What may be the start of a
 * mark cut in two waits for the next piece.
 *
 * @internal
 */
final class StreamedMarks
{
    /** The longest start of a mark, in any of its forms, that is not a whole one. */
    private const int LONGEST_START = 11;

    private string $held = '';

    public function __invoke(string $text, int $phase): string
    {
        $text = TextMarks::strip($this->held.$text);
        $this->held = '';

        if (0 !== ($phase & \PHP_OUTPUT_HANDLER_FINAL)) {
            return $text;
        }

        $end = substr($text, -self::LONGEST_START);
        $this->held = substr($end, strcspn($end, "\xF4\\&%"));

        return substr($text, 0, \strlen($text) - \strlen($this->held));
    }
}
