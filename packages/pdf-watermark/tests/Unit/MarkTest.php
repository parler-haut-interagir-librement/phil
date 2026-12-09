<?php

declare(strict_types=1);

namespace Phil\PdfWatermark\Tests\Unit;

use Phil\PdfWatermark\Exception\InvalidMark;
use Phil\PdfWatermark\Mark;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Mark::class)]
#[CoversClass(InvalidMark::class)]
final class MarkTest extends TestCase
{
    #[TestWith(['Ada Lovelace', 'Ada Lovelace'])]
    #[TestWith(["  Ada \t\n Lovelace  ", 'Ada Lovelace'])]
    #[TestWith(["Ada\u{00A0}Lovelace", 'Ada Lovelace'])]
    public function testRunsOfWhitespaceBecomeOneSpace(string $text, string $mark): void
    {
        self::assertSame($mark, Mark::of($text)->text);
    }

    public function testTheMarkOfASoldCopyJoinsTheBuyerAndTheOrder(): void
    {
        self::assertSame('Zoé Côté · A-1042', Mark::forBuyer(' Zoé  Côté', 'A-1042 ')->text);
    }

    public function testAMarkHoldsUpTo200Characters(): void
    {
        self::assertSame(200, mb_strlen(Mark::of(str_repeat('é', 200))->text));

        $this->expectException(InvalidMark::class);
        $this->expectExceptionMessageIs('The text of a mark holds 1 to 200 characters.');

        Mark::of(str_repeat('é', 201));
    }

    #[TestWith([''])]
    #[TestWith([" \t "])]
    public function testAnEmptyMarkIsRefused(string $text): void
    {
        $this->expectException(InvalidMark::class);
        $this->expectExceptionMessageIs('The text of a mark holds 1 to 200 characters.');

        Mark::of($text);
    }

    #[TestWith(["Ada\x07"])]
    #[TestWith(["Ada\u{200B}Lovelace"])]
    #[TestWith(["Ada\u{E000}"])]
    public function testAControlCharacterIsRefused(string $text): void
    {
        $this->expectException(InvalidMark::class);
        $this->expectExceptionMessageIs('The text of a mark holds a control character.');

        Mark::of($text);
    }

    public function testATextThatIsNotUtf8IsRefused(): void
    {
        $this->expectException(InvalidMark::class);
        $this->expectExceptionMessageIs('The text of a mark is not UTF-8.');

        Mark::of("Zo\xE9");
    }

    public function testTheTextIsDrawnInWindows1252WithAQuestionMarkForTheRest(): void
    {
        self::assertSame("Zo\xE9 \x80 \x96 ? ?", Mark::of('Zoé € – 日 Ā')->latin());
    }

    public function testTheQuestionMarkStandsInWhateverTheSubstituteCharacterOfMbstring(): void
    {
        $substitute = mb_substitute_character();
        mb_substitute_character('none');

        try {
            self::assertSame('? ?', Mark::of('日 ?')->latin());
        } finally {
            mb_substitute_character($substitute);
        }
    }

    public function testTheInformationKeepsTheTextInUtf16(): void
    {
        self::assertSame("\xFE\xFF\x00Z\x00o\x00\xE9\x26\x05", Mark::of('Zoé★')->utf16());
    }
}
