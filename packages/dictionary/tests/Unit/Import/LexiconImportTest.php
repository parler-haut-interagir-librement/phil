<?php

declare(strict_types=1);

namespace Phil\Dictionary\Tests\Unit\Import;

use Phil\Dictionary\Exception\InvalidLexicalData;
use Phil\Dictionary\Import\ImportedLexicon;
use Phil\Dictionary\Import\LexiconImport;
use Phil\Dictionary\Import\Lines;
use Phil\Dictionary\Import\Rejection;
use Phil\Dictionary\SpellCheck;
use Phil\Dictionary\WordListSpeller;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LexiconImport::class)]
#[CoversClass(ImportedLexicon::class)]
#[CoversClass(Rejection::class)]
#[CoversClass(Lines::class)]
final class LexiconImportTest extends TestCase
{
    public function testTheWordsAreTakenAndTheLinesItCannotTakeAreSetAside(): void
    {
        $imported = LexiconImport::read([
            "\u{FEFF}Valombre\t12\n",
            "# the dragons of the campaign\r\n",
            "  # an indented comment\n",
            "   \n",
            "Drakkar\n",
            "VALOMBRE\t3\n",
            "Mont Valombre\n",
            "Élodie\t-4\n",
            "Élodie\tsouvent\n",
            "Élodie\t1\t2\n",
            "Élodie\u{200B}\n",
            "\t7\n",
            str_repeat('a', 65)."\n",
            "dr\xE9akkar\n",
            str_repeat('é', 64)."\t0\n",
            '  1000  ',
        ]);

        self::assertSame(['Valombre' => 12, 'Drakkar' => 1, str_repeat('é', 64) => 0, 1000 => 1], $imported->frequencies);
        self::assertEquals([
            new Rejection(6, "VALOMBRE\t3", 'The word is already listed on line 1.'),
            new Rejection(7, 'Mont Valombre', 'A line holds one word, without spaces or control characters.'),
            new Rejection(8, "Élodie\t-4", 'The frequency is a whole number, zero or more.'),
            new Rejection(9, "Élodie\tsouvent", 'The frequency is a whole number, zero or more.'),
            new Rejection(10, "Élodie\t1\t2", 'A line holds a word, then a tab and its frequency at most.'),
            new Rejection(11, "Élodie\u{200B}", 'A line holds one word, without spaces or control characters.'),
            new Rejection(12, "\t7", 'A line opens with its word.'),
            new Rejection(13, str_repeat('a', 65), 'A word is 64 characters long at most.'),
            new Rejection(14, 'dr?akkar', 'The line is not written in UTF-8.'),
        ], $imported->rejections);
        self::assertSame(['Valombre', 'Drakkar', str_repeat('é', 64), '1000'], $imported->projectLexicon()->words());
    }

    public function testTheMarkOfAnEncodingOpensOnlyTheFirstLine(): void
    {
        $imported = LexiconImport::read(["Valombre\n", "\u{FEFF}Drakkar\n"]);

        self::assertSame(['Valombre'], array_keys($imported->frequencies));
        self::assertSame(2, $imported->rejections[0]->line);
    }

    public function testAFrequencyOfEighteenDigitsAtMostIsTaken(): void
    {
        $imported = LexiconImport::read(["dragon\t".str_repeat('9', 18), "drac\t".str_repeat('9', 19), "drake\t 5 "]);

        self::assertSame(['dragon' => 999_999_999_999_999_999, 'drake' => 5], $imported->frequencies);
        self::assertCount(1, $imported->rejections);
    }

    public function testTheTextOfARejectedLineIsCut(): void
    {
        $imported = LexiconImport::read([str_repeat('é', 300)]);

        self::assertSame(str_repeat('é', Rejection::TEXT_LENGTH), $imported->rejections[0]->text);
    }

    public function testTheWordsServeASpellerAndALexicon(): void
    {
        $imported = LexiconImport::read(["dragon\t30", "dagon\t2", 'Valombre']);
        $check = new SpellCheck(new WordListSpeller(['fr' => $imported->frequencies]), $imported->projectLexicon());

        self::assertSame(['dragon', 'dagon'], $check->check('dargon', 'fr')->candidates);
        self::assertTrue($check->check('valombre', 'fr')->isKnown);
    }

    public function testAFileIsReadLineByLine(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'lexicon');
        self::assertIsString($path);
        file_put_contents($path, "Valombre\t4\nDrakkar\nValombre\n");

        try {
            $imported = LexiconImport::readFile($path);
        } finally {
            unlink($path);
        }

        self::assertSame(['Valombre' => 4, 'Drakkar' => 1], $imported->frequencies);
        self::assertEquals([new Rejection(3, 'Valombre', 'The word is already listed on line 1.')], $imported->rejections);
    }

    public function testAFileWithoutReadPermissionIsRefused(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'lexicon');
        self::assertIsString($path);
        chmod($path, 0o000);
        if (is_readable($path)) {
            unlink($path);
            self::markTestSkipped('The tests run as a user who reads any file.');
        }

        try {
            LexiconImport::readFile($path);
            self::fail('An unreadable file was read.');
        } catch (InvalidLexicalData $invalidLexicalData) {
            self::assertSame(\sprintf('The file "%s" cannot be read.', $path), $invalidLexicalData->getMessage());
        } finally {
            unlink($path);
        }
    }

    public function testAFileThatCannotBeReadIsRefused(): void
    {
        $this->expectException(InvalidLexicalData::class);
        $this->expectExceptionMessageIs(\sprintf('The file "%s" cannot be read.', __DIR__));

        LexiconImport::readFile(__DIR__);
    }
}
