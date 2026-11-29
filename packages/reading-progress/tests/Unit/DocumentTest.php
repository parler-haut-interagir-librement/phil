<?php

declare(strict_types=1);

namespace Phil\ReadingProgress\Tests\Unit;

use Phil\ReadingProgress\Anchoring;
use Phil\ReadingProgress\Block;
use Phil\ReadingProgress\Document;
use Phil\ReadingProgress\Exception\InvalidDocument;
use Phil\ReadingProgress\Exception\InvalidPosition;
use Phil\ReadingProgress\Location;
use Phil\ReadingProgress\Position;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Document::class)]
#[CoversClass(Location::class)]
#[CoversClass(InvalidDocument::class)]
#[CoversClass(InvalidPosition::class)]
final class DocumentTest extends TestCase
{
    private function document(): Document
    {
        // 11, 0 and 10 characters: 21 characters, a weight of 24.
        return new Document('chapter-1', [new Block('a', 'Hello world'), new Block('b'), new Block('c', 'abcdefghij')]);
    }

    public function testItKeepsItsIdentifierBlocksAndLength(): void
    {
        $document = $this->document();

        self::assertSame('chapter-1', $document->id);
        self::assertCount(3, $document->blocks);
        self::assertSame(21, $document->length);
        self::assertTrue($document->has('b'));
        self::assertFalse($document->has('z'));
        self::assertSame('abcdefghij', $document->block('c')->text);
    }

    /**
     * @return iterable<string, array{string, int, int}>
     */
    public static function percents(): iterable
    {
        yield 'the start' => ['a', 0, 4];
        yield 'the end of the first block' => ['a', 11, 50];
        yield 'a block without text' => ['b', 0, 54];
        yield 'the middle of the last block' => ['c', 5, 79];
        yield 'one before the end' => ['c', 9, 95];
        yield 'the end' => ['c', 10, 100];
        yield 'beyond the end of a block' => ['a', 400, 50];
        yield 'beyond the end of the last block' => ['c', 400, 100];
    }

    #[DataProvider('percents')]
    public function testPercentAt(string $blockId, int $offset, int $percent): void
    {
        self::assertSame($percent, $this->document()->percentAt(new Position($blockId, $offset)));
    }

    public function testABlockWithoutTextStillCounts(): void
    {
        $figures = new Document('gallery', [new Block('f1'), new Block('f2'), new Block('f3'), new Block('f4')]);

        self::assertSame(25, $figures->percentAt(new Position('f1')));
        self::assertSame(75, $figures->percentAt(new Position('f3', 5)));
        self::assertSame(100, $figures->percentAt(new Position('f4')));
        self::assertSame(0, $figures->length);
    }

    /**
     * @return iterable<string, array{string, int, int}>
     */
    public static function charactersAfter(): iterable
    {
        yield 'the start' => ['a', 0, 21];
        yield 'the end of the first block' => ['a', 11, 10];
        yield 'a block without text' => ['b', 0, 10];
        yield 'the middle of the last block' => ['c', 4, 6];
        yield 'the end' => ['c', 10, 0];
        yield 'beyond the end' => ['c', 99, 0];
    }

    #[DataProvider('charactersAfter')]
    public function testCharactersAfter(string $blockId, int $offset, int $characters): void
    {
        self::assertSame($characters, $this->document()->charactersAfter(new Position($blockId, $offset)));
    }

    public function testMinutesLeftRoundUp(): void
    {
        $document = $this->document();
        $start = new Position('a');

        self::assertSame(1, $document->minutesLeft($start));
        self::assertSame(3, $document->minutesLeft($start, 10));
        self::assertSame(3, $document->minutesLeft($start, 7));
        self::assertSame(21, $document->minutesLeft($start, 1));
        self::assertSame(1, $document->minutesLeft($start, Document::MAX_CHARACTERS_PER_MINUTE));
        self::assertSame(0, $document->minutesLeft(new Position('c', 10), 1));
    }

    public function testMinutesLeftAssumesAThousandCharactersAMinute(): void
    {
        $start = new Position('a');

        self::assertSame(2, new Document('d', [new Block('a', str_repeat('x', 2_000))])->minutesLeft($start));
        self::assertSame(3, new Document('d', [new Block('a', str_repeat('x', 2_001))])->minutesLeft($start));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function refusedSpeeds(): iterable
    {
        yield 'zero' => [0];
        yield 'beyond the fastest' => [100_001];
    }

    #[DataProvider('refusedSpeeds')]
    public function testRefusedSpeeds(int $speed): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIsOrContains('A reading speed is from 1 to 100000 characters a minute.');

        $this->document()->minutesLeft(new Position('a'), $speed);
    }

    public function testPositionAtTakesTheQuoteFromTheText(): void
    {
        $document = new Document('d', [new Block('p', str_repeat('é', 10).str_repeat('x', 40))]);

        $position = $document->positionAt('p', 5);
        self::assertSame('p', $position->blockId);
        self::assertSame(5, $position->offset);
        self::assertSame(str_repeat('é', 5).str_repeat('x', 27), $position->quote);
        self::assertSame(32, Document::QUOTE_LENGTH);
        self::assertSame('', $document->positionAt('p', 50)->quote);
        self::assertSame(0, $document->positionAt('p')->offset);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function refusedOffsets(): iterable
    {
        yield 'negative' => [-1];
        yield 'beyond the text' => [12];
    }

    #[DataProvider('refusedOffsets')]
    public function testPositionAtRefusesAnOffsetOutsideTheText(int $offset): void
    {
        $this->expectException(InvalidPosition::class);
        $this->expectExceptionMessageIsOrContains('The block "a" holds 11 characters: an offset in it is from 0 to 11.');

        $this->document()->positionAt('a', $offset);
    }

    public function testAnUnknownBlockIsRefused(): void
    {
        $this->expectException(InvalidPosition::class);
        $this->expectExceptionMessageIsOrContains('The document "chapter-1" holds no block "z".');

        $this->document()->percentAt(new Position('z'));
    }

    public function testAnUnknownBlockIsRefusedForTheCharactersAfter(): void
    {
        $this->expectException(InvalidPosition::class);

        $this->document()->charactersAfter(new Position('z'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedIdentifiers(): iterable
    {
        yield 'empty' => [''];
        yield '129 characters' => [str_repeat('a', 129)];
        yield 'starting with a colon' => [':a'];
    }

    #[DataProvider('refusedIdentifiers')]
    public function testRefusedIdentifiers(string $id): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIsOrContains('A document identifier is 1 to 128 letters, digits, "_", ".", ":" or "-", not starting with ".", ":" or "-".');

        new Document($id, [new Block('a')]);
    }

    public function testADocumentWithoutBlocksIsRefused(): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIsOrContains('A document holds at least one block.');

        new Document('d', []);
    }

    public function testTheMostBlocks(): void
    {
        $blocks = [];

        for ($i = 0; $i < Document::MAX_BLOCKS; ++$i) {
            $blocks[] = new Block('b'.$i);
        }

        self::assertCount(20_000, new Document('d', $blocks)->blocks);

        $blocks[] = new Block('one-more');

        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIsOrContains('A document holds at most 20000 blocks.');

        new Document('d', $blocks);
    }

    public function testTwoBlocksOfOneIdentifierAreRefused(): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIsOrContains('The document holds two blocks "1".');

        new Document('d', [new Block('1'), new Block('2'), new Block('1')]);
    }

    public function testTheMostCharacters(): void
    {
        $long = new Block('long', str_repeat('a', Document::MAX_LENGTH));

        self::assertSame(4_000_000, new Document('d', [$long, new Block('figure')])->length);

        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIsOrContains('A document holds at most 4000000 characters.');

        new Document('d', [$long, new Block('more', 'a')]);
    }

    public function testLocatingABlockThatIsGoneByItsQuote(): void
    {
        $document = new Document('d', [new Block('a', 'one two'), new Block('b', 'two three'), new Block('c', 'three')]);

        $location = $document->locate(new Position('gone', 40, 'three'));

        self::assertSame(Anchoring::Moved, $location->anchoring);
        self::assertFalse($location->isLost());
        self::assertEquals(new Position('b', 4, 'three'), $location->position);
        self::assertEquals(new Position('a', 4, 'two'), $document->locate(new Position('gone', 0, 'two'))->position, 'the first block that holds it');

        $accented = new Document('d', [new Block('x', 'Déjà vu, déjà lu')]);
        self::assertEquals(new Position('x', 5, 'vu'), $accented->locate(new Position('gone', 0, 'vu'))->position, 'an offset in characters');
        self::assertEquals(new Position('x', 0, 'Déjà'), $accented->locate(new Position('gone', 9, 'Déjà'))->position);
    }

    public function testAPositionWhoseBlockAndQuoteAreGoneIsLost(): void
    {
        $document = $this->document();

        foreach ([new Position('gone', 3), new Position('gone', 3, 'nowhere')] as $position) {
            $location = $document->locate($position);

            self::assertSame(Anchoring::Lost, $location->anchoring);
            self::assertNull($location->position);
            self::assertTrue($location->isLost());
        }
    }

    public function testAPositionWithoutQuote(): void
    {
        $document = $this->document();
        $inside = new Position('a', 4);
        $atTheEnd = new Position('a', 11);

        self::assertSame($inside, $document->locate($inside)->position);
        self::assertSame(Anchoring::Exact, $document->locate($inside)->anchoring);
        self::assertSame($atTheEnd, $document->locate($atTheEnd)->position);
        self::assertSame(Anchoring::Exact, $document->locate($atTheEnd)->anchoring);

        $beyond = $document->locate(new Position('a', 12));
        self::assertSame(Anchoring::Clamped, $beyond->anchoring);
        self::assertEquals(new Position('a', 11), $beyond->position);
    }

    public function testTheQuoteAtTheStoredOffset(): void
    {
        $position = new Position('a', 6, 'wor');
        $location = $this->document()->locate($position);

        self::assertSame(Anchoring::Exact, $location->anchoring);
        self::assertSame($position, $location->position);
    }

    /**
     * @return iterable<string, array{string, int, int}>
     */
    public static function movedQuotes(): iterable
    {
        // "the cat and the cat": "cat" at 4 and 16.
        yield 'as near before as after' => ['the cat and the cat', 10, 4];
        yield 'nearer before' => ['the cat and the cat', 9, 4];
        yield 'nearer after' => ['the cat and the cat', 11, 16];
        yield 'only after' => ['xx cat', 0, 3];
        yield 'only before, at the start' => ['cat xxxxx', 5, 0];
        yield 'only before, one character before' => ['abcat', 3, 2];
        yield 'before an offset beyond the text' => ['xx cat', 50, 3];
    }

    #[DataProvider('movedQuotes')]
    public function testTheNearestOccurrenceOfTheQuote(string $text, int $offset, int $found): void
    {
        $location = new Document('d', [new Block('p', $text)])->locate(new Position('p', $offset, 'cat'));

        self::assertSame(Anchoring::Moved, $location->anchoring);
        self::assertEquals(new Position('p', $found, 'cat'), $location->position);
    }

    public function testABlockThatNoLongerHoldsTheQuote(): void
    {
        $document = $this->document();

        $rewritten = $document->locate(new Position('c', 3, 'xyz'));
        self::assertSame(Anchoring::Clamped, $rewritten->anchoring);
        self::assertEquals(new Position('c', 3, 'defghij'), $rewritten->position);

        $shorter = $document->locate(new Position('c', 30, 'xyz'));
        self::assertSame(Anchoring::Clamped, $shorter->anchoring);
        self::assertEquals(new Position('c', 10, ''), $shorter->position);
    }

    /**
     * @return iterable<string, array{string, string, int, int}>
     */
    public static function accentedQuotes(): iterable
    {
        // Offsets and quotes count characters, not bytes.
        yield 'exact after accents' => ['àà été àà', 'été', 3, 3];
        yield 'only after, past accents' => ['àà àà été', 'été', 0, 6];
        yield 'only before, past accents' => ['été àà àà', 'été', 8, 0];
        yield 'nearer before, with accents' => ['été àà été àà àà', 'été', 3, 0];
        yield 'nearer after, with accents' => ['été àà été àà àà', 'été', 5, 7];
        yield 'before within the reach of the quote' => ['ééé àé', 'éé', 3, 1];
    }

    #[DataProvider('accentedQuotes')]
    public function testQuotesWithAccentsAreFoundByCharacters(string $text, string $quote, int $offset, int $found): void
    {
        $location = new Document('d', [new Block('p', $text)])->locate(new Position('p', $offset, $quote));

        self::assertEquals(new Position('p', $found, $quote), $location->position);
        self::assertSame($offset === $found ? Anchoring::Exact : Anchoring::Moved, $location->anchoring);
    }

    public function testASearchAcrossBlocksCountsCharactersFromTheBlockStart(): void
    {
        $document = new Document('d', [new Block('a', 'none'), new Block('b', 'éa cat')]);

        self::assertEquals(new Position('b', 3, 'cat'), $document->locate(new Position('gone', 0, 'cat'))->position);
    }
}
