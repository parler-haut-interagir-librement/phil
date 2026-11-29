<?php

declare(strict_types=1);

namespace Phil\ReadingProgress\Tests\Unit;

use Phil\ReadingProgress\Document;
use Phil\ReadingProgress\Exception\InvalidPosition;
use Phil\ReadingProgress\Position;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Position::class)]
#[CoversClass(InvalidPosition::class)]
final class PositionTest extends TestCase
{
    public function testDefaults(): void
    {
        $position = new Position('p1');

        self::assertSame('p1', $position->blockId);
        self::assertSame(0, $position->offset);
        self::assertSame('', $position->quote);
    }

    public function testBounds(): void
    {
        $position = new Position(str_repeat('b', 128), Document::MAX_LENGTH, str_repeat('📖', Position::MAX_QUOTE_LENGTH));

        self::assertSame(Document::MAX_LENGTH, $position->offset);
        self::assertSame(64, Position::MAX_QUOTE_LENGTH);
        self::assertSame(str_repeat('📖', 64), $position->quote);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedIdentifiers(): iterable
    {
        yield 'empty' => [''];
        yield '129 characters' => [str_repeat('a', 129)];
        yield 'starting with a dash' => ['-a'];
        yield 'a trailing new line' => ["a\n"];
    }

    #[DataProvider('refusedIdentifiers')]
    public function testRefusedIdentifiers(string $id): void
    {
        $this->expectException(InvalidPosition::class);
        $this->expectExceptionMessageIsOrContains('A position names a block by an identifier of 1 to 128 letters, digits, "_", ".", ":" or "-".');

        new Position($id);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function refusedOffsets(): iterable
    {
        yield 'negative' => [-1];
        yield 'beyond the longest document' => [Document::MAX_LENGTH + 1];
    }

    #[DataProvider('refusedOffsets')]
    public function testRefusedOffsets(int $offset): void
    {
        $this->expectException(InvalidPosition::class);
        $this->expectExceptionMessageIsOrContains('An offset is from 0 to 4000000 characters.');

        new Position('a', $offset);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedQuotes(): iterable
    {
        yield '65 characters' => [str_repeat('a', 65)];
        yield 'not UTF-8' => ["caf\xE9"];
    }

    #[DataProvider('refusedQuotes')]
    public function testRefusedQuotes(string $quote): void
    {
        $this->expectException(InvalidPosition::class);
        $this->expectExceptionMessageIsOrContains('A quote is UTF-8 text of at most 64 characters.');

        new Position('a', 0, $quote);
    }
}
