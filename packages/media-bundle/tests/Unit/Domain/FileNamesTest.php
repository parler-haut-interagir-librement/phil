<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Domain\ValueObject\FileInfo;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The attacks a file name carries: characters that hide its real extension or break a log line, a name a spreadsheet
 * runs as a formula once listed in an export, and letters lost on their way to a storage key.
 */
#[CoversClass(FileInfo::class)]
#[CoversClass(Media::class)]
final class FileNamesTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function hiddenCharacters(): iterable
    {
        yield 'a null byte' => ["shell.php\0.jpg"];
        yield 'a right-to-left override' => ["invoice\u{202E}fdp.exe"];
        yield 'a left-to-right isolate' => ["a\u{2066}.jpg"];
        yield 'a zero width space' => ["a\u{200B}.jpg"];
        yield 'a byte order mark' => ["\u{FEFF}a.jpg"];
        yield 'a soft hyphen' => ["a\u{AD}b.jpg"];
        yield 'a line feed' => ["a\nb.jpg"];
        yield 'a tab inside' => ["a\tb.jpg"];
        yield 'a delete' => ["a\x7Fb.jpg"];
        yield 'a next line' => ["a\u{85}b.jpg"];
        yield 'a trailing line feed' => ["a.jpg\n"];
        yield 'a leading tab' => ["\ta.jpg"];
        yield 'a leading carriage return' => ["\ra.jpg"];
        yield 'bytes that are not UTF-8' => ["a\xFF.jpg"];
    }

    #[DataProvider('hiddenCharacters')]
    public function testANameWithAControlOrFormatCharacterIsRefused(string $name): void
    {
        $this->expectException(InvalidMedia::class);
        $this->expectExceptionMessageIsOrContains('A file name holds no control or format character, such as a null byte, a line break or a bidirectional mark.');

        FileInfo::of($name, 'image/jpeg', 1);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function formulas(): iterable
    {
        yield 'an equals sign' => ['=HYPERLINK("http://x")'];
        yield 'a plus sign' => ['+cmd.csv'];
        yield 'a minus sign' => ['-2+3.csv'];
        yield 'an at sign' => ['@SUM(A1).xlsx'];
        yield 'after spaces' => ['  =1+1.csv'];
    }

    /**
     * OWASP CSV injection: a name listed in an export is a cell a spreadsheet may run.
     */
    #[DataProvider('formulas')]
    public function testANameThatStartsAsAFormulaIsRefused(string $name): void
    {
        $this->expectException(InvalidMedia::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('A file name does not start with "=", "+", "-" or "@", which a spreadsheet runs as a formula; "%s" does.', trim($name)));

        FileInfo::of($name, 'text/csv', 1);
    }

    public function testThoseSignsAreKeptInsideAName(): void
    {
        self::assertSame(['a-b.csv', 'a=b+c@d.csv', 'été.jpg'], [FileInfo::of('a-b.csv', 'text/csv', 1)->filename, FileInfo::of('a=b+c@d.csv', 'text/csv', 1)->filename, FileInfo::of('été.jpg', 'image/jpeg', 1)->filename]);
    }

    public function testANameIsNormalizedToItsComposedForm(): void
    {
        $decomposed = "e\u{301}te\u{301}.jpg";

        self::assertSame('été.jpg', FileInfo::of($decomposed, 'image/jpeg', 1)->filename);
        self::assertSame(str_repeat('é', 255), FileInfo::of(str_repeat("e\u{301}", 255), 'image/jpeg', 1)->filename);
        self::assertSame("e\u{301}", FileInfo::recorded("e\u{301}", 'image/jpeg', 1)->filename);
    }

    public function testARecordedNameIsReadAsItWasAccepted(): void
    {
        foreach (['=old.csv', '-draft.pdf', "a\u{202E}b.jpg"] as $name) {
            $file = FileInfo::recorded($name, 'image/jpeg', 1, 2, 3);
            self::assertSame([$name, 'image/jpeg', 1, 2, 3], [$file->filename, $file->mimeType, $file->size, $file->width, $file->height]);
            self::assertMatchesRegularExpression('/^[A-Za-z0-9._-]+$/D', $file->safeFilename());

            $media = Media::upload($file, null, new DateTimeImmutable('2026-12-15 12:00 UTC'));
            self::assertSame($name, $media->file()->filename);
            $media->replace(FileInfo::of('new.jpg', 'image/jpeg', 4), new DateTimeImmutable('2026-12-15 13:00 UTC'));
            self::assertSame('new.jpg', $media->file()->filename);
        }

        $this->expectException(InvalidMedia::class);
        $this->expectExceptionMessageIsOrContains('A file name is 1 to 255 characters, without a slash; "a/b" is not.');

        FileInfo::recorded('a/b', 'image/jpeg', 1);
    }

    public function testARecordedFileIsStillChecked(): void
    {
        $this->expectException(InvalidMedia::class);
        $this->expectExceptionMessageIsOrContains('"image" is not a media type.');

        FileInfo::recorded('a', 'image', 1);
    }

    public function testARenamedMediumFollowsTheRulesOfANewName(): void
    {
        $media = Media::upload(FileInfo::of('a.csv', 'text/csv', 1), null, new DateTimeImmutable('2026-12-15 12:00 UTC'));

        $this->expectException(InvalidMedia::class);

        $media->rename('=a.csv');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function accentedNames(): iterable
    {
        yield 'accents' => ['été.jpg', 'ete.jpg'];
        yield 'spaces and brackets' => ['Été 2026 (final).PNG', 'Ete-2026-final.PNG'];
        yield 'an underscore and symbols' => ['mon_fichier & co@x.pdf', 'mon-fichier-co-x.pdf'];
        yield 'a number in brackets' => ['résumé (1).docx', 'resume-1.docx'];
        yield 'Greek' => ['Ελληνικά.pdf', 'Ellenika.pdf'];
        yield 'Japanese' => ['日本.png', 'ri-ben.png'];
        yield 'a ligature' => ['ﬁn.txt', 'fin.txt'];
        yield 'capitals only' => ['ÉÉÉ', 'EEE'];
        yield 'quotes' => ['une "fête".png', 'une-fete.png'];
        yield 'nothing left' => ['...', 'file'];
        yield 'dashes and dots at the ends' => ['a.b-', 'a.b'];
        yield 'emoji only' => ['🎉.gif', 'gif'];
    }

    #[DataProvider('accentedNames')]
    public function testTheSafeNameIsAnAsciiSlugOfEachPart(string $sent, string $safe): void
    {
        self::assertSame($safe, FileInfo::of($sent, 'application/octet-stream', 1)->safeFilename());
    }

    public function testTheStoredNameKeepsTheLettersOfAnAccentedName(): void
    {
        self::assertSame(['ete.jpg', 'Ete-2026-final.png'], [FileInfo::of('été.php.jpg', 'image/jpeg', 1)->storedFilename(), FileInfo::of('Été 2026 (final).PNG', 'image/png', 1)->storedFilename()]);
    }

    /**
     * 251 times `双`, `shuang` in ASCII, would be a name no disk takes and a key longer than its column.
     */
    public function testAStoredNameFitsADiskAndTheColumnOfItsKey(): void
    {
        $long = FileInfo::of(str_repeat('双', 251).'.jpg', 'image/jpeg', 1);
        self::assertGreaterThan(400, \strlen($long->safeFilename()));
        self::assertMatchesRegularExpression('/^[a-z-]{199,200}\.jpg$/D', $long->storedFilename());

        $media = Media::upload($long, null, new DateTimeImmutable('2026-12-30 12:00 UTC'));
        self::assertLessThanOrEqual(400, \strlen($media->storageKey()));

        self::assertSame(str_repeat('a', 200).'.jpg', FileInfo::of(str_repeat('a', 200).'.jpg', 'image/jpeg', 1)->storedFilename());
        self::assertSame(str_repeat('a', 199).'.jpg', FileInfo::of(str_repeat('a', 199).' b.jpg', 'image/jpeg', 1)->storedFilename(), 'The cut leaves no hyphen at the end.');
    }
}
