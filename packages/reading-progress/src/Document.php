<?php

declare(strict_types=1);

namespace Phil\ReadingProgress;

use Phil\ReadingProgress\Exception\InvalidDocument;
use Phil\ReadingProgress\Exception\InvalidPosition;

/**
 * A long text as the reader goes through it: an identifier and its blocks in reading order. The application builds it
 * from its own content each time it is needed; the library keeps none of it.
 *
 * Each block weighs its number of characters plus one, so a figure without a caption still counts as a step: the
 * percent read goes from almost 0 at the start of the first block to 100 at the end of the last one.
 */
final readonly class Document
{
    /** The identifier of a document, a block or a reader: 1 to 128 letters, digits, "_", ".", ":" or "-". */
    public const string ID_PATTERN = '/\A[A-Za-z0-9_][A-Za-z0-9_.:-]{0,127}\z/';

    /** The most blocks of a document. */
    public const int MAX_BLOCKS = 20_000;

    /** The most characters of a document, all blocks together: a long book, with room to spare. */
    public const int MAX_LENGTH = 4_000_000;

    /** The length of the quote `positionAt()` takes, in characters. */
    public const int QUOTE_LENGTH = 32;

    /** The fastest reading speed `minutesLeft()` accepts, in characters a minute. */
    public const int MAX_CHARACTERS_PER_MINUTE = 100_000;

    /** The number of characters of the document, all blocks together. */
    public int $length;

    /** @var array<string, int> the place of each block in `$blocks`, by identifier */
    private array $indexes;

    /** @var list<int> the weight of the blocks before each block */
    private array $weightsBefore;

    private int $weight;

    /**
     * @param list<Block> $blocks the blocks in reading order
     *
     * @throws InvalidDocument when the identifier does not match `ID_PATTERN`, the document holds no block, more than
     *                         `MAX_BLOCKS` blocks, two blocks of one identifier or more than `MAX_LENGTH` characters
     */
    public function __construct(
        public string $id,
        public array $blocks,
    ) {
        if (1 !== preg_match(self::ID_PATTERN, $id)) {
            throw InvalidDocument::because('A document identifier is 1 to 128 letters, digits, "_", ".", ":" or "-", not starting with ".", ":" or "-".');
        }

        if ([] === $blocks) {
            throw InvalidDocument::because('A document holds at least one block.');
        }

        if (\count($blocks) > self::MAX_BLOCKS) {
            throw InvalidDocument::because(\sprintf('A document holds at most %d blocks.', self::MAX_BLOCKS));
        }

        $indexes = [];
        $weightsBefore = [];
        $length = 0;

        foreach ($blocks as $index => $block) {
            if (isset($indexes[$block->id])) {
                throw InvalidDocument::because(\sprintf('The document holds two blocks "%s".', $block->id));
            }

            $indexes[$block->id] = $index;
            $weightsBefore[] = $length + $index;
            $length += $block->length;

            if ($length > self::MAX_LENGTH) {
                throw InvalidDocument::because(\sprintf('A document holds at most %d characters.', self::MAX_LENGTH));
            }
        }

        $this->indexes = $indexes;
        $this->weightsBefore = $weightsBefore;
        $this->length = $length;
        $this->weight = $length + \count($blocks);
    }

    public function has(string $blockId): bool
    {
        return isset($this->indexes[$blockId]);
    }

    /**
     * @throws InvalidPosition when the document holds no block `$blockId`
     */
    public function block(string $blockId): Block
    {
        return $this->blocks[$this->indexOf($blockId)];
    }

    /**
     * The position at `$offset` characters into the block `$blockId`, with the quote of the text from there.
     *
     * @throws InvalidPosition when the document holds no such block, or the offset is outside 0 to the block's length
     */
    public function positionAt(string $blockId, int $offset = 0): Position
    {
        $block = $this->block($blockId);

        if ($offset < 0 || $offset > $block->length) {
            throw InvalidPosition::because(\sprintf('The block "%s" holds %d characters: an offset in it is from 0 to %2$d.', $blockId, $block->length));
        }

        return new Position($blockId, $offset, mb_substr($block->text, $offset, self::QUOTE_LENGTH, 'UTF-8'));
    }

    /**
     * How far the position is through the document, in whole percents rounded down: 100 only at the end of the last
     * block. An offset beyond its block's text counts as the end of the block.
     *
     * @throws InvalidPosition when the document holds no block of the position
     */
    public function percentAt(Position $position): int
    {
        $index = $this->indexOf($position->blockId);
        $reached = $this->weightsBefore[$index] + min($position->offset, $this->blocks[$index]->length) + 1;

        return intdiv($reached * 100, $this->weight);
    }

    /**
     * The number of characters after the position, to the end of the document.
     *
     * @throws InvalidPosition when the document holds no block of the position
     */
    public function charactersAfter(Position $position): int
    {
        $index = $this->indexOf($position->blockId);
        $read = $this->weightsBefore[$index] - $index + min($position->offset, $this->blocks[$index]->length);

        return $this->length - $read;
    }

    /**
     * The whole minutes left to read from the position at the reader's speed, rounded up: 0 only at the end.
     *
     * @param int $charactersPerMinute the reader's speed, from 1 to `MAX_CHARACTERS_PER_MINUTE`; about 1,000 for an
     *                                 adult reading prose in English or French
     *
     * @throws InvalidDocument when the speed is outside its bounds
     * @throws InvalidPosition when the document holds no block of the position
     */
    public function minutesLeft(Position $position, int $charactersPerMinute = 1_000): int
    {
        if ($charactersPerMinute < 1 || $charactersPerMinute > self::MAX_CHARACTERS_PER_MINUTE) {
            throw InvalidDocument::because(\sprintf('A reading speed is from 1 to %d characters a minute.', self::MAX_CHARACTERS_PER_MINUTE));
        }

        return intdiv($this->charactersAfter($position) + $charactersPerMinute - 1, $charactersPerMinute);
    }

    /**
     * Finds a stored position again in the document as it is now. In its block, the quote at the stored offset, or the
     * occurrence of the quote nearest that offset; in a block that no longer holds the quote, the offset kept within the
     * text, with the quote of the text there; in a document without the block, the first block that holds the quote.
     * A position whose block and quote are both gone is lost.
     */
    public function locate(Position $position): Location
    {
        if (!$this->has($position->blockId)) {
            return $this->search($position->quote);
        }

        $block = $this->block($position->blockId);
        $offset = min($position->offset, $block->length);

        if ('' === $position->quote) {
            return $position->offset > $block->length
                ? new Location(new Position($block->id, $offset), Anchoring::Clamped)
                : new Location($position, Anchoring::Exact);
        }

        $quoteLength = mb_strlen($position->quote, 'UTF-8');

        if (mb_substr($block->text, $offset, $quoteLength, 'UTF-8') === $position->quote) {
            return new Location($position, Anchoring::Exact);
        }

        $after = mb_strpos($block->text, $position->quote, $offset, 'UTF-8');
        $before = mb_strrpos(mb_substr($block->text, 0, $offset + $quoteLength, 'UTF-8'), $position->quote, encoding: 'UTF-8');
        $nearest = match (true) {
            false === $before => $after,
            false === $after => $before,
            default => $offset - $before <= $after - $offset ? $before : $after,
        };

        if (false === $nearest) {
            return new Location($this->positionAt($block->id, $offset), Anchoring::Clamped);
        }

        return new Location(new Position($block->id, $nearest, $position->quote), Anchoring::Moved);
    }

    private function search(string $quote): Location
    {
        if ('' !== $quote) {
            foreach ($this->blocks as $block) {
                // Both texts are valid UTF-8, so a match of bytes starts on a character: the search runs on bytes,
                // and only the block that holds the quote counts its characters.
                $byte = strpos($block->text, $quote);

                if (false !== $byte) {
                    return new Location(new Position($block->id, mb_strlen(substr($block->text, 0, $byte), 'UTF-8'), $quote), Anchoring::Moved);
                }
            }
        }

        return new Location(null, Anchoring::Lost);
    }

    private function indexOf(string $blockId): int
    {
        return $this->indexes[$blockId] ?? throw InvalidPosition::because(\sprintf('The document "%s" holds no block "%s".', $this->id, $blockId));
    }
}
