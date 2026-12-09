<?php

declare(strict_types=1);

namespace Phil\Passwords\Tests\Unit\Data;

use Generator;
use LogicException;
use Phil\Passwords\Data\CommonPasswordsImporter;
use Phil\Passwords\Exception\InvalidDictionary;
use Phil\Passwords\Strength\Dictionary;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CommonPasswordsImporter::class)]
final class CommonPasswordsImporterTest extends TestCase
{
    public function testTheCountIsTheOneAsvsAsksFor(): void
    {
        self::assertSame(3000, CommonPasswordsImporter::COUNT);
    }

    public function testKeepsTheMeasuredOrderLowercaseTheFirstOfEachEntry(): void
    {
        $selected = new CommonPasswordsImporter()->select(["123456\n", "Password\r\n", "123456789\n", "password\n", "Été\n", "été\n", "qwerty\n"], 4);

        self::assertSame(['123456', 'password', '123456789', 'été'], $selected);
    }

    public function testStopsReadingOnceTheCountIsReached(): void
    {
        $lines = (static function (): Generator {
            yield 'a';
            yield 'b';

            throw new LogicException('The list was read past the count.');
        })();

        self::assertSame(['a', 'b'], new CommonPasswordsImporter()->select($lines, 2));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unusableLines(): iterable
    {
        yield 'empty' => [''];
        yield 'only a line feed' => ["\n"];
        yield 'not UTF-8' => ["caf\xE9"];
        yield 'a tab inside' => ["pass\tword"];
        yield 'a null byte' => ["pass\0word"];
        yield 'longer than the estimator reads' => [str_repeat('é', Dictionary::MAX_ENTRY_LENGTH + 1)];
    }

    #[DataProvider('unusableLines')]
    public function testSkipsALineTheEstimatorCouldNeverMatch(string $line): void
    {
        self::assertSame(['first', 'second'], new CommonPasswordsImporter()->select(['first', $line, 'second'], 2));
    }

    public function testKeepsAnEntryOfTheLongestLengthTheEstimatorReads(): void
    {
        $longest = str_repeat('é', Dictionary::MAX_ENTRY_LENGTH);

        self::assertSame([$longest], new CommonPasswordsImporter()->select([$longest], 1));
    }

    public function testKeepsSpacesAndSymbolsAsTheyAre(): void
    {
        self::assertSame([' p@ss w0rd! '], new CommonPasswordsImporter()->select([' P@ss W0rd! '], 1));
    }

    public function testRefusesAListTooShort(): void
    {
        $this->expectExceptionObject(new InvalidDictionary('The list holds 2 entries the estimator can use; 3 are needed.'));

        new CommonPasswordsImporter()->select(['a', 'A', 'b', ''], 3);
    }

    public function testTheDefaultCountIsAsvs(): void
    {
        $this->expectExceptionObject(new InvalidDictionary('The list holds 1 entries the estimator can use; 3000 are needed.'));

        new CommonPasswordsImporter()->select(['a']);
    }

    public function testRendersTheNoticeAboveTheEntries(): void
    {
        $php = new CommonPasswordsImporter()->render(['123456', "it's", 'é'], "Source: a list\n\nMIT\n");

        self::assertSame(
            "<?php\n\ndeclare(strict_types=1);\n\n// Source: a list\n//\n// MIT\n\nreturn [\n    '123456',\n    'it\\'s',\n    'é',\n];\n",
            $php,
        );
    }

    public function testTheRenderedFileGivesTheEntriesBack(): void
    {
        $entries = ['123456', "it's", 'back\\slash', 'trailing\\', '$dollar', 'é'];
        $file = tempnam(sys_get_temp_dir(), 'passwords');
        self::assertIsString($file);

        try {
            file_put_contents($file, new CommonPasswordsImporter()->render($entries, 'Notice'));

            self::assertSame($entries, require $file);
        } finally {
            unlink($file);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeNotices(): iterable
    {
        yield 'end of PHP' => ['Copyright ?> echo 1;'];
        yield 'carriage return' => ["Copyright\rme"];
        yield 'not UTF-8' => ["Copyright Andr\xE9"];
    }

    #[DataProvider('unsafeNotices')]
    public function testRefusesANoticeThatCannotBeAComment(string $notice): void
    {
        $this->expectExceptionObject(new InvalidDictionary('The notice of the dictionary is plain text, without "?>".'));

        new CommonPasswordsImporter()->render(['a'], "Source\n".$notice);
    }
}
