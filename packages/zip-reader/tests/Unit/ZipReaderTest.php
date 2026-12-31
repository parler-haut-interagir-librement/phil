<?php

declare(strict_types=1);

namespace Phil\ZipReader\Tests\Unit;

use Phil\ZipReader\Archive;
use Phil\ZipReader\Entry;
use Phil\ZipReader\Exception\ArchiveProblem;
use Phil\ZipReader\Exception\ArchiveRefused;
use Phil\ZipReader\Exception\TemporaryFileFailed;
use Phil\ZipReader\Internal\Directory;
use Phil\ZipReader\Limits;
use Phil\ZipReader\Tests\Support\RawEntry;
use Phil\ZipReader\Tests\Support\Zip;
use Phil\ZipReader\ZipReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;
use ZipArchive;

#[CoversClass(ZipReader::class)]
#[CoversClass(Directory::class)]
#[CoversClass(Entry::class)]
#[CoversClass(TemporaryFileFailed::class)]
#[CoversClass(Archive::class)]
final class ZipReaderTest extends TestCase
{
    /** The flag of a name written in UTF-8. */
    private const int UTF8 = 0x800;

    public function testTheFilesAreListedInTheirOrderWithoutTheDirectories(): void
    {
        $archive = new ZipReader()->openString(Zip::build(static function (ZipArchive $zip): void {
            $zip->addEmptyDir('content');
            $zip->addFromString('content/b.html', 'Hello');
            $zip->addFromString('12', '');
            $zip->addFromString('é/a.html', 'Bonjour');
        }));

        self::assertSame(['content/b.html', '12', 'é/a.html'], $archive->files());
        self::assertSame([1, 2, 3], array_column($archive->entries(), 'index'));
        self::assertSame(5, $archive->entry('content/b.html')->bytes);
        self::assertSame(crc32('Hello'), $archive->entry('content/b.html')->crc32);
        self::assertTrue($archive->has('12'));
        self::assertFalse($archive->has('content'));
    }

    public function testAnArchiveIsOpenedFromAFile(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'phil-zip-reader');

        if (false === $path) {
            throw new RuntimeException('No temporary file.');
        }

        try {
            file_put_contents($path, Zip::of(['a.txt' => 'Hello']));
            $archive = new ZipReader()->open($path);
            self::assertSame('Hello', $archive->read('a.txt'));
            $archive->close();
            self::assertFileExists($path);
        } finally {
            unlink($path);
        }
    }

    public function testAMissingFileOrADirectoryIsRefused(): void
    {
        foreach ([__DIR__.'/missing.zip', __DIR__] as $path) {
            try {
                new ZipReader()->open($path);
                self::fail('The path is opened.');
            } catch (ArchiveRefused $archiveRefused) {
                self::assertSame(ArchiveProblem::Unreadable, $archiveRefused->reason);
            }
        }
    }

    public function testTheLimitsAreInclusive(): void
    {
        $contents = Zip::of(['a' => 'aaaaa', 'b' => 'bbbbb']);
        $archive = new ZipReader(new Limits(archiveBytes: \strlen($contents), entries: 2, entryBytes: 5, totalBytes: 10))->openString($contents);

        self::assertCount(2, $archive->files());

        // Up to a mebibyte, the ratio is not looked at.
        $blank = new ZipReader(new Limits(ratio: 1))->openString(Zip::of(['blank' => str_repeat("\0", 1024 * 1024)]));
        self::assertSame(['blank'], $blank->files());
    }

    #[DataProvider('refusedArchives')]
    public function testAnArchiveIsRefused(string $contents, Limits $limits, ArchiveProblem $reason, ?string $entry = null, ?int $limit = null): void
    {
        try {
            new ZipReader($limits)->openString($contents);
            self::fail('The archive is opened.');
        } catch (ArchiveRefused $archiveRefused) {
            self::assertSame($reason, $archiveRefused->reason);
            self::assertSame($entry, $archiveRefused->entry);
            self::assertSame($limit, $archiveRefused->limit);
        }
    }

    /**
     * @return iterable<string, array{0: string, 1: Limits, 2: ArchiveProblem, 3?: ?string, 4?: ?int}>
     */
    public static function refusedArchives(): iterable
    {
        yield 'empty' => ['', new Limits(), ArchiveProblem::NotZip];
        yield 'not an archive' => ['not a zip', new Limits(), ArchiveProblem::NotZip];
        yield 'large archive' => ['not a zip', new Limits(archiveBytes: 8), ArchiveProblem::ArchiveTooLarge, null, 8];
        yield 'too many entries' => [Zip::of(['a' => 'a', 'b' => 'b', 'c' => 'c']), new Limits(entries: 2), ArchiveProblem::TooManyEntries, null, 2];
        yield 'parent' => [Zip::of(['../evil.php' => 'x']), new Limits(), ArchiveProblem::UnsafePath, '../evil.php'];
        yield 'absolute' => [Zip::of(['/etc/cron.d/evil' => 'x']), new Limits(), ArchiveProblem::UnsafePath, '/etc/cron.d/evil'];
        yield 'parent directory' => [Zip::build(static fn (ZipArchive $zip): bool => $zip->addEmptyDir('../up')), new Limits(), ArchiveProblem::UnsafePath, '../up'];
        yield 'twice by case' => [Zip::of(['Index.html' => 'a', 'index.HTML' => 'b']), new Limits(), ArchiveProblem::DuplicateName, 'index.HTML'];
        yield 'twice by a final sigma' => [Zip::of(['ΟΔΟΣ' => 'a', 'οδος' => 'b']), new Limits(), ArchiveProblem::DuplicateName, 'οδος'];
        yield 'link' => [self::withMode(ZipArchive::OPSYS_UNIX, 0o120777), new Limits(), ArchiveProblem::SymbolicLink, 'file'];
        yield 'link of macOS' => [self::withMode(ZipArchive::OPSYS_OS_X, 0o120777), new Limits(), ArchiveProblem::SymbolicLink, 'file'];
        yield 'encrypted' => [Zip::build(static function (ZipArchive $zip): void {
            $zip->addFromString('secret.txt', 'x');
            $zip->setEncryptionName('secret.txt', ZipArchive::EM_AES_256, 'a password');
        }), new Limits(), ArchiveProblem::Encrypted, 'secret.txt'];
        yield 'large file' => [Zip::of(['a' => str_repeat('a', 11)]), new Limits(entryBytes: 10), ArchiveProblem::EntryTooLarge, 'a', 10];
        yield 'large contents' => [Zip::of(['a' => 'aaaaaa', 'b' => 'bbbbb']), new Limits(totalBytes: 10), ArchiveProblem::ContentsTooLarge, null, 10];
        yield 'bomb' => [Zip::of(['bomb' => str_repeat("\0", 2 * 1024 * 1024)]), new Limits(ratio: 100), ArchiveProblem::CompressedTooMuch, 'bomb', 100];
        yield 'twice exactly' => [Zip::raw([new RawEntry('a', 'one'), new RawEntry('a', 'two')]), new Limits(), ArchiveProblem::DuplicateName, 'a'];
        yield 'files that share their data' => [Zip::raw([new RawEntry('a', str_repeat('x', 500)), new RawEntry('b', str_repeat('x', 500), offset: 0)]), new Limits(), ArchiveProblem::OverlappingEntries, 'b'];
        yield 'more compressed bytes than the archive' => [Zip::raw([new RawEntry('a', 'aaaaa', compressedBytes: 1_000_000)]), new Limits(), ArchiveProblem::OverlappingEntries, 'a'];
        yield 'directory with contents' => [Zip::raw([new RawEntry('a/', 'hidden')]), new Limits(), ArchiveProblem::UnsafePath, 'a/'];
        yield 'control character' => [Zip::raw([new RawEntry("a\x01b", 'x', flags: self::UTF8)]), new Limits(), ArchiveProblem::UnsafePath, 'a?b'];
        yield 'second name that leaves the archive' => [Zip::raw([new RawEntry('a.txt', 'x', extra: self::unicodeName('a.txt', '../evil'))]), new Limits(), ArchiveProblem::UnsafePath, '../evil'];
        yield 'encrypted the old way' => [Zip::raw([new RawEntry('a', 'x', flags: 1)]), new Limits(), ArchiveProblem::Encrypted, 'a'];
        yield 'negative size' => [Zip::raw([self::zip64(-1, 5)]), new Limits(), ArchiveProblem::InvalidEntry];
        yield 'negative compressed size' => [Zip::raw([self::zip64(5, -1)]), new Limits(), ArchiveProblem::InvalidEntry];
        yield 'more entries announced than written' => [Zip::raw([new RawEntry('a', 'x')], count: 5), new Limits(), ArchiveProblem::NotZip];
        yield 'fewer entries announced than written' => [Zip::raw([new RawEntry('a', 'x'), new RawEntry('b', 'x')], count: 1), new Limits(), ArchiveProblem::NotZip];
    }

    public function testAnArchiveCutAnywhereIsRefused(): void
    {
        $contents = Zip::of(['a.txt' => str_repeat('Hello ', 30), 'b/c.txt' => 'World']);

        for ($length = 0; $length < \strlen($contents); ++$length) {
            try {
                new ZipReader()->openString(substr($contents, 0, $length));
                self::fail(\sprintf('The archive cut at %d bytes is opened.', $length));
            } catch (ArchiveRefused $archiveRefused) {
                self::assertSame(ArchiveProblem::NotZip, $archiveRefused->reason);
            }
        }
    }

    public function testANameIsReadAsTheZipExtensionGivesIt(): void
    {
        // Cut at a null byte, and read as CP437 when it does not say that it is UTF-8.
        $archive = new ZipReader()->openString(Zip::raw([new RawEntry("a.php\0.jpg", 'x'), new RawEntry("\x82t\x82.txt", 'y')]));

        self::assertSame(['a.php', 'été.txt'], $archive->files());
    }

    public function testTheTemporaryFileGoesWithTheArchive(): void
    {
        $closed = new ZipReader()->openString(Zip::of(['a' => 'a']));
        $path = $this->temporaryFile($closed);
        self::assertFileExists($path);
        $closed->close();
        self::assertFileDoesNotExist($path);

        $forgotten = new ZipReader()->openString(Zip::of(['a' => 'a']));
        $path = $this->temporaryFile($forgotten);
        self::assertFileExists($path);
        unset($forgotten);
        self::assertFileDoesNotExist($path);
    }

    public function testTheModeOfAnOrdinaryFileOrOfAnotherSystemIsAccepted(): void
    {
        self::assertSame(['file'], new ZipReader()->openString(self::withMode(ZipArchive::OPSYS_UNIX, 0o100644))->files());
        self::assertSame(['file'], new ZipReader()->openString(self::withMode(ZipArchive::OPSYS_DOS, 0o120777))->files());
    }

    private static function withMode(int $system, int $mode): string
    {
        return Zip::build(static function (ZipArchive $zip) use ($system, $mode): void {
            $zip->addFromString('file', '/etc/passwd');
            $zip->setExternalAttributesName('file', $system, $mode << 16);
        });
    }

    /**
     * An entry whose real sizes are in its ZIP64 field.
     */
    private static function zip64(int $bytes, int $compressedBytes): RawEntry
    {
        return new RawEntry('a', 'aaaaa', bytes: 0xFFFFFFFF, compressedBytes: 0xFFFFFFFF, extra: pack('vvPP', 1, 16, $bytes, $compressedBytes));
    }

    /**
     * The field of Info-ZIP that gives an entry another name.
     */
    private static function unicodeName(string $name, string $other): string
    {
        return pack('vvCV', 0x7075, 5 + \strlen($other), 1, crc32($name)).$other;
    }

    private function temporaryFile(Archive $archive): string
    {
        $file = new ReflectionProperty($archive, 'file')->getValue($archive);
        self::assertIsResource($file);

        return stream_get_meta_data($file)['uri'] ?? '';
    }

    public function testAFullDiskIsNotTheFaultOfTheArchive(): void
    {
        self::assertSame('The archive cannot be kept in a temporary file.', new TemporaryFileFailed()->getMessage());
    }
}
