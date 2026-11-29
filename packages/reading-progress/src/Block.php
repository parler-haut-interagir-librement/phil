<?php

declare(strict_types=1);

namespace Phil\ReadingProgress;

use Phil\ReadingProgress\Exception\InvalidDocument;

/**
 * One block of a document, in reading order: a paragraph, a heading, a list, a quotation, or a figure whose text is its
 * caption or nothing. Its identifier is the one the page gives the block, such as the identifier of a block of UJO
 * (Universal JSON Output); its text is what the reader reads of it.
 */
final readonly class Block
{
    /** The longest text of a block, in bytes, read before its characters are counted. */
    public const int MAX_BYTES = 4 * Document::MAX_LENGTH;

    /** The number of characters of the text, Unicode code points. */
    public int $length;

    /**
     * @throws InvalidDocument when the identifier does not match `Document::ID_PATTERN`, or the text is not UTF-8 or is
     *                         longer than `MAX_BYTES` bytes
     */
    public function __construct(
        public string $id,
        public string $text = '',
    ) {
        if (1 !== preg_match(Document::ID_PATTERN, $id)) {
            throw InvalidDocument::because('A block identifier is 1 to 128 letters, digits, "_", ".", ":" or "-", not starting with ".", ":" or "-".');
        }

        if (\strlen($text) > self::MAX_BYTES) {
            throw InvalidDocument::because(\sprintf('The text of a block is at most %d bytes long.', self::MAX_BYTES));
        }

        if (!mb_check_encoding($text, 'UTF-8')) {
            throw InvalidDocument::because(\sprintf('The text of the block "%s" is not UTF-8.', $id));
        }

        $this->length = mb_strlen($text, 'UTF-8');
    }
}
