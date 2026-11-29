# Documents and positions

## Documents and blocks

A `Document` is an identifier and its `Block`s in reading order. A block is an identifier and a text; its `length` is
its number of characters, in Unicode code points. The library keeps nothing between requests: the application builds
the document from its content each time.

| Bound | Value |
|---|---|
| An identifier of a document, a block or a reader | 1 to 128 letters, digits, `_`, `.`, `:` or `-`, not starting with `.`, `:` or `-` (`Document::ID_PATTERN`) |
| Blocks of a document | 1 to 20,000 (`Document::MAX_BLOCKS`), identifiers all different |
| Characters of a document, all blocks together | at most 4,000,000 (`Document::MAX_LENGTH`) |
| Bytes of the text of one block | at most 16,000,000 (`Block::MAX_BYTES`), valid UTF-8 |

A document outside these bounds throws `InvalidDocument`.

## Positions

A `Position` is where a reader is: the block identifier, the offset in the block's text in characters, and a quote of
up to 64 characters of the text from that offset (`Position::MAX_QUOTE_LENGTH`).

`Document::positionAt($blockId, $offset)` builds the position the page reports, with a quote of 32 characters taken
from the document itself (`Document::QUOTE_LENGTH`): the server trusts its own text more than a quote a browser sends.
It throws `InvalidPosition` for a block the document does not hold or an offset outside the block's text.

What the page reports is its choice: the first block in view at offset 0 is enough for most pages; a page that knows
the character at the top of the screen sends its offset too. A browser counts offsets in UTF-16 code units, the library
in code points: the two differ only on characters outside the Basic Multilingual Plane, such as emoji, and the quote
corrects the difference once the position is found again.

## The percent read

`Document::percentAt($position)` gives how far a position is through the document, in whole percents rounded down.
Each block weighs its number of characters plus one, so a figure without a caption still counts as a step: the first
character of the document is close to 0 %, and only the end of the last block is 100 %. An offset beyond its block's
text counts as the end of the block.

## The time left

`Document::charactersAfter($position)` gives the characters from the position to the end of the document, and
`Document::minutesLeft($position, $charactersPerMinute)` the whole minutes they take at the reader's speed, rounded
up: 0 only at the end. The speed is from 1 to 100,000 characters a minute and defaults to 1,000, about the pace of an
adult reading prose in English or French; a page lets the reader set their own.

## Finding a position again

Once a text is edited, a stored position may no longer point at the same words. `Document::locate($position)` finds it
again and returns a `Location`: the position to resume at, or none, and an `Anchoring`.

| Anchoring | When |
|---|---|
| `Exact` | The block holds the quote at the stored offset, or the position has no quote and its offset still fits the block |
| `Moved` | The block holds the quote elsewhere: the occurrence nearest the stored offset, the earlier one on a tie; or the block is gone and another block holds the quote: the first one in reading order |
| `Clamped` | The block remains but no longer holds the quote, or is now shorter: the offset is kept within its text, with a new quote from there |
| `Lost` | Neither the block nor the quote remains: `Location::$position` is null and `isLost()` is true |

```php
$location = $document->locate($stored);

if (!$location->isLost()) {
    // scroll to $location->position->blockId, then to its offset
}
```

Each search reads the text of one block, or of every block when the block is gone: its cost grows with the length of
the document, within the bounds above.
