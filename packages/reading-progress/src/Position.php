<?php

declare(strict_types=1);

namespace Phil\ReadingProgress;

use Phil\ReadingProgress\Exception\InvalidPosition;

/**
 * Where a reader is in a document: the block, the offset in its text in characters, and a short quote of the text from
 * that offset. The quote finds the place again once the document changes, as `Document::locate()` does; the offset
 * alone serves while the text stays the same.
 *
 * `Document::positionAt()` builds a position with its quote from the document itself, which a page trusts more than a
 * quote a browser sends.
 */
final readonly class Position
{
    /** The longest quote, in characters. */
    public const int MAX_QUOTE_LENGTH = 64;

    /**
     * @param int $offset the offset in the block's text, in Unicode code points, up to `Document::MAX_LENGTH`
     *
     * @throws InvalidPosition when the block identifier does not match `Document::ID_PATTERN`, the offset is outside 0
     *                         to `Document::MAX_LENGTH`, or the quote is not UTF-8 or is longer than `MAX_QUOTE_LENGTH`
     *                         characters
     */
    public function __construct(
        public string $blockId,
        public int $offset = 0,
        public string $quote = '',
    ) {
        if (1 !== preg_match(Document::ID_PATTERN, $blockId)) {
            throw InvalidPosition::because('A position names a block by an identifier of 1 to 128 letters, digits, "_", ".", ":" or "-".');
        }

        if ($offset < 0 || $offset > Document::MAX_LENGTH) {
            throw InvalidPosition::because(\sprintf('An offset is from 0 to %d characters.', Document::MAX_LENGTH));
        }

        if (!mb_check_encoding($quote, 'UTF-8') || mb_strlen($quote, 'UTF-8') > self::MAX_QUOTE_LENGTH) {
            throw InvalidPosition::because(\sprintf('A quote is UTF-8 text of at most %d characters.', self::MAX_QUOTE_LENGTH));
        }
    }
}
