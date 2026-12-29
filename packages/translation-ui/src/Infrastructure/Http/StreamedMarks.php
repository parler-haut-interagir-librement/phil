<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Infrastructure\Http;

use Phil\TranslationUi\Application\TextMarks;

/**
 * Removes the marks of an answer written piece by piece, as the handler of an output buffer. The last word waits for the
 * next piece: it may end in the middle of a mark, or be the start of an address. The spaces after a mark wait with it.
 *
 * @internal
 */
final class StreamedMarks
{
    /** The bytes after which a line break ends a word: a file of data may have no space at all. */
    private const int LONG = 65_536;

    /**
     * The last word of a text read backwards. A space does not end it after another one, nor after what may be the end of a
     * mark, whatever its form.
     */
    private const string LAST_WORD = '/^(?:[^ "\'<>]++| (?=[\x00-\x20\xA0-\xB2;0-9a-f]|\z))*+/i';

    private string $held = '';

    public function __invoke(string $text, int $phase): string
    {
        if (0 !== ($phase & \PHP_OUTPUT_HANDLER_FINAL)) {
            return TextMarks::strip($this->held.$text);
        }

        $word = \strlen($this->held) < self::LONG && 1 === preg_match(self::LAST_WORD, strrev($text), $match)
            ? \strlen($match[0])
            : strcspn(strrev($text), " \"'<>\n");

        if ($word === \strlen($text)) {
            $this->held .= $text;

            return '';
        }

        // With its bracket, the word may be a tag.
        $whole = $this->held.substr($text, 0, -$word - 1);
        $this->held = substr($text, -$word - 1);

        return TextMarks::strip($whole);
    }
}
