<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit\Domain;

use Phil\CommerceQuickOrderBundle\Domain\Exception\QuickOrderRefused;
use Phil\CommerceQuickOrderBundle\Domain\Paste\PastedLine;
use Phil\CommerceQuickOrderBundle\Domain\Paste\PastedText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PastedText::class)]
#[CoversClass(PastedLine::class)]
final class PastedTextTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function readableRows(): iterable
    {
        yield 'a tab' => ["DICE-D20\t3", 'DICE-D20', 3];
        yield 'a semicolon' => ['DICE-D20;3', 'DICE-D20', 3];
        yield 'a comma' => ['DICE-D20,3', 'DICE-D20', 3];
        yield 'a space' => ['DICE-D20 3', 'DICE-D20', 3];
        yield 'several spaces' => ['DICE-D20    3', 'DICE-D20', 3];
        yield 'spaces around a cell' => [' DICE-D20 ; 3 ', 'DICE-D20', 3];
        yield 'a code alone' => ['DICE-D20', 'DICE-D20', 1];
        yield 'a trailing empty cell' => ["DICE-D20\t3\t\t", 'DICE-D20', 3];
        yield 'a code and an empty cell' => ['DICE-D20;', 'DICE-D20', 1];
        yield 'a plus sign' => ['DICE-D20;+3', 'DICE-D20', 3];
        yield 'leading zeros' => ['DICE-D20;0003', 'DICE-D20', 3];
        yield 'the most units' => ['DICE-D20;9999', 'DICE-D20', 9_999];
        yield 'a tab before a semicolon' => ["A;B\t5", 'A;B', 5];
        yield 'a semicolon before a comma' => ['A,B;5', 'A,B', 5];
        yield 'the longest code' => [str_repeat('x', 128).';2', str_repeat('x', 128), 2];
    }

    #[DataProvider('readableRows')]
    public function testARowIsRead(string $row, string $code, int $quantity): void
    {
        self::assertEquals([PastedLine::read(1, $code, $quantity)], PastedText::parse($row, 500, 65_536)->lines);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadableRows(): iterable
    {
        yield 'three cells' => ['DICE;3;red'];
        yield 'an empty code' => [';3'];
        yield 'empty cells only' => [';;'];
        yield 'a code too long' => [str_repeat('x', 129).';1'];
        yield 'a code outside ASCII' => ['DÉ;1'];
        yield 'a decimal quantity' => ['DICE;1.5'];
        yield 'a word for a quantity' => ['DICE;three'];
        yield 'a header' => ['sku;quantity'];
        yield 'a sign alone' => ['DICE;+'];
        yield 'a quantity on two cells' => ['DICE;1 2'];
        yield 'a space inside a code, before a comma' => ['A B,5'];
    }

    #[DataProvider('unreadableRows')]
    public function testARowIsUnreadable(string $row): void
    {
        self::assertEquals([PastedLine::unreadable(1)], PastedText::parse($row, 500, 65_536)->lines);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedQuantities(): iterable
    {
        yield 'zero' => ['0'];
        yield 'negative' => ['-2'];
        yield 'negative zero' => ['-0'];
        yield 'past the most' => ['10000'];
        yield 'past PHP_INT_MAX' => ['99999999999999999999999'];
        yield 'below PHP_INT_MIN' => ['-99999999999999999999999'];
    }

    #[DataProvider('refusedQuantities')]
    public function testAQuantityIsRefusedWithItsCode(string $quantity): void
    {
        self::assertEquals([PastedLine::quantityRefused(1, 'DICE')], PastedText::parse('DICE;'.$quantity, 500, 65_536)->lines);
    }

    public function testBlankLinesAreSkippedAndKeepTheNumbering(): void
    {
        $lines = PastedText::parse("A;1\r\n\r\n  \t \rB;2\nC;3\n", 500, 65_536)->lines;

        self::assertEquals([PastedLine::read(1, 'A', 1), PastedLine::read(4, 'B', 2), PastedLine::read(5, 'C', 3)], $lines);
    }

    public function testAByteOrderMarkIsDropped(): void
    {
        self::assertEquals([PastedLine::read(1, 'A', 2)], PastedText::parse("\u{FEFF}A;2", 500, 65_536)->lines);
    }

    public function testAByteOrderMarkElsewhereIsKept(): void
    {
        self::assertEquals([PastedLine::unreadable(1)], PastedText::parse("A\u{FEFF};2", 500, 65_536)->lines);
    }

    public function testAnEmptyPasteHasNoLine(): void
    {
        self::assertSame([], PastedText::parse('', 500, 65_536)->lines);
    }

    public function testATextAsLongAsTheLimitIsRead(): void
    {
        self::assertCount(1, PastedText::parse(str_pad('A;1', 1_024), 500, 1_024)->lines);
    }

    public function testATextLongerThanTheLimitIsRefused(): void
    {
        $this->expectException(QuickOrderRefused::class);
        $this->expectExceptionMessageIs('A paste holds at most 1024 bytes.');

        PastedText::parse(str_pad('A;1', 1_025), 500, 1_024);
    }

    public function testAsManyLinesAsTheLimitAreRead(): void
    {
        self::assertCount(2, PastedText::parse("A\n\n\nB\n", 2, 65_536)->lines);
    }

    public function testMoreLinesThanTheLimitAreRefused(): void
    {
        $this->expectException(QuickOrderRefused::class);
        $this->expectExceptionMessageIs('A paste holds at most 2 lines.');

        PastedText::parse("A\nB\nC", 2, 65_536);
    }
}
