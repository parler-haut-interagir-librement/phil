<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Tests\Unit\Internal;

use Phil\ContentArchive\Exception\InvalidArchive;
use Phil\ContentArchive\Exception\InvalidConfiguration;
use Phil\ContentArchive\Internal\ZipFile;
use Phil\ContentArchive\Limits;
use Phil\ContentArchive\Tests\Unit\Fixture\Zip;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * The ZIP file itself, as a person makes it again and as an attacker forges it.
 */
#[CoversClass(ZipFile::class)]
#[CoversClass(Limits::class)]
final class ZipFileTest extends TestCase
{
    public function testFilesReadBack(): void
    {
        $files = ['manifest.json' => '{}', 'a/b.md' => str_repeat('x', 5000), 'media/p.png' => str_repeat('y', 5000), 'empty.md' => ''];

        self::assertSame($files, new ZipFile(new Limits())->read(new ZipFile(new Limits())->write($files, 1_766_500_000)));
    }

    public function testMediaAlreadyCompressedAreStored(): void
    {
        $bytes = new ZipFile(new Limits())->write(['a.md' => str_repeat('x', 5000), 'p.png' => str_repeat('y', 5000), 'p.PNG' => str_repeat('y', 5000)], 1_766_500_000);
        $path = (string) tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($path, $bytes);
        $zip = new ZipArchive();
        $zip->open($path);

        $methods = [];

        foreach (['a.md', 'p.png', 'p.PNG'] as $name) {
            $stat = $zip->statName($name);
            self::assertIsArray($stat);
            self::assertSame(1_766_500_000, $stat['mtime']);
            $methods[] = $stat['comp_method'];
        }

        $zip->close();
        unlink($path);
        self::assertSame([ZipArchive::CM_DEFLATE, ZipArchive::CM_STORE, ZipArchive::CM_DEFLATE], $methods);
    }

    public function testAFolderZippedAgainByTheFinderIsLookedThrough(): void
    {
        $bytes = Zip::pack([
            'site/' => '',
            'site/manifest.json' => '{}',
            'site/content/' => '',
            'site/content/a.md' => 'a',
            'site/.DS_Store' => 'x',
            'site/content/.DS_Store' => 'x',
            'site/Thumbs.db' => 'x',
            'site/content/desktop.ini' => 'x',
            '__MACOSX/site/._manifest.json' => 'x',
            '__MACOSX/._site' => 'x',
        ]);

        self::assertSame(['manifest.json' => '{}', 'content/a.md' => 'a'], new ZipFile(new Limits())->read($bytes));
    }

    public function testAFolderBesideAnotherFileIsNotLookedThrough(): void
    {
        self::assertSame(['a/x.md' => '1', 'b/y.md' => '2'], new ZipFile(new Limits())->read(Zip::pack(['a/x.md' => '1', 'b/y.md' => '2'])));
        self::assertSame(['a/x.md' => '1', 'ab.md' => '2'], new ZipFile(new Limits())->read(Zip::pack(['a/x.md' => '1', 'ab.md' => '2'])));
        self::assertSame(['a/manifest.json' => '1', 'manifest.json' => '2'], new ZipFile(new Limits())->read(Zip::pack(['a/manifest.json' => '1', 'manifest.json' => '2'])));
    }

    public function testAnArchiveOfNoFile(): void
    {
        self::assertSame([], new ZipFile(new Limits())->read(Zip::pack(['a/' => ''])));
    }

    public function testNamesThatLookLikeNoiseAreKept(): void
    {
        $files = ['a.DS_Store' => '1', 'x__MACOSX/a' => '2', 'desktop.ini.md' => '3'];

        self::assertSame($files, new ZipFile(new Limits())->read(Zip::pack($files)));
    }

    #[DataProvider('brokenArchives')]
    public function testABrokenArchiveIsRefused(string $bytes, string $message): void
    {
        $before = $this->temporaryFiles();
        error_clear_last();

        try {
            new ZipFile(new Limits())->read($bytes);
            self::fail('The archive is read.');
        } catch (InvalidArchive $invalidArchive) {
            self::assertSame($message, $invalidArchive->getMessage());
        }

        self::assertNull(error_get_last());
        self::assertSame($before, $this->temporaryFiles());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function brokenArchives(): iterable
    {
        $bytes = Zip::pack(['a.md' => str_repeat('text ', 100)]);
        $stored = Zip::pack(['a.md' => 'the text'], static function (ZipArchive $zip): void {
            $zip->setCompressionName('a.md', ZipArchive::CM_STORE);
        });
        $directory = (int) strrpos($bytes, "PK\x01\x02");

        yield 'nothing' => ['', 'The file is not a ZIP archive.'];
        yield 'another file' => ['%PDF-1.7 no archive', 'The file is not a ZIP archive.'];
        yield 'a truncated archive' => [substr($bytes, 0, -30), 'The file is not a ZIP archive.'];
        yield 'another checksum' => [str_replace('the text', 'The text', $stored), 'The entry 0 of the archive cannot be read.'];
        yield 'an entry smaller than it says' => [substr_replace($bytes, pack('V', 5000), $directory + 24, 4), 'The entry 0 of the archive cannot be read.'];
        yield 'an entry of four gigabytes' => [substr_replace($bytes, pack('V', 0xFFFFFFF0), $directory + 24, 4), 'A file of the archive is larger than 67108864 bytes.'];
        yield 'an entry of a negative size' => [self::zip64(-5), 'A file of the archive is larger than 67108864 bytes.'];
        yield 'two files of the same name' => [str_replace('b.md', 'a.md', Zip::pack(['a.md' => '1', 'b.md' => '2'])), 'The archive holds two files of the same name.'];
        yield 'an encrypted entry' => [Zip::pack(['a.md' => 'secret'], static function (ZipArchive $zip): void {
            $zip->setEncryptionName('a.md', ZipArchive::EM_AES_256, 'secret');
        }), 'The entry 0 of the archive cannot be read.'];
    }

    public function testAnEntryLargerThanItSaysIsCut(): void
    {
        $bytes = Zip::pack(['a.md' => str_repeat('text ', 100)]);

        self::assertSame(['a.md' => 'tex'], new ZipFile(new Limits())->read(substr_replace($bytes, pack('V', 3), (int) strrpos($bytes, "PK\x01\x02") + 24, 4)));
        self::assertSame(['a.md' => 'x'], new ZipFile(new Limits())->read(self::zip64(1)));
    }

    public function testTheTemporaryFileIsRemoved(): void
    {
        $before = $this->temporaryFiles();
        $zip = new ZipFile(new Limits());

        $zip->read($zip->write(['a.md' => 'x'], 0));

        self::assertSame($before, $this->temporaryFiles());
    }

    #[DataProvider('limits')]
    public function testEachLimitHoldsForTheWriterAndTheReader(Limits $enough, Limits $short, string $message): void
    {
        $files = ['aa.md' => '12345', 'b.md' => '1234'];
        $bytes = new ZipFile($enough)->write($files, 1_766_500_000);
        self::assertSame($files, new ZipFile($enough)->read($bytes));

        foreach ([static fn (): string => new ZipFile($short)->write($files, 1_766_500_000), static fn (): array => new ZipFile($short)->read($bytes)] as $use) {
            try {
                $use();
                self::fail('The limit is not held.');
            } catch (InvalidArchive $invalidArchive) {
                self::assertSame($message, $invalidArchive->getMessage());
            }
        }
    }

    /**
     * @return iterable<string, array{Limits, Limits, string}>
     */
    public static function limits(): iterable
    {
        $size = \strlen(new ZipFile(new Limits())->write(['aa.md' => '12345', 'b.md' => '1234'], 1_766_500_000));

        yield 'the archive' => [new Limits(archiveBytes: $size), new Limits(archiveBytes: $size - 1), \sprintf('The archive is larger than %d bytes.', $size - 1)];
        yield 'the entries' => [new Limits(entries: 2), new Limits(entries: 1), 'The archive holds more than 1 files.'];
        yield 'an entry' => [new Limits(entryBytes: 5), new Limits(entryBytes: 4), 'A file of the archive is larger than 4 bytes.'];
        yield 'the total, names included' => [new Limits(totalBytes: 18), new Limits(totalBytes: 17), 'The files of the archive are larger than 17 bytes.'];
    }

    public function testABombIsRefusedBeforeItIsUncompressed(): void
    {
        $bytes = Zip::pack(['a.md' => str_repeat("\0", 20_000_000)]);
        self::assertLessThan(100_000, \strlen($bytes));
        memory_reset_peak_usage();
        $before = memory_get_usage();

        try {
            new ZipFile(new Limits(entryBytes: 1_000_000))->read($bytes);
            self::fail('The bomb is read.');
        } catch (InvalidArchive) {
            self::assertLessThan(5_000_000, memory_get_peak_usage() - $before);
        }
    }

    public function testTheDefaultLimits(): void
    {
        $limits = new Limits();

        self::assertSame([268_435_456, 25_000, 67_108_864, 268_435_456, 1_000_000], [$limits->archiveBytes, $limits->entries, $limits->entryBytes, $limits->totalBytes, $limits->jsonValues]);
        self::assertSame(1, new Limits(1, 1, 1, 1, 1)->entries);
    }

    #[DataProvider('noLimits')]
    public function testALimitIsOneOrMore(int $archive, int $entries, int $entry, int $total, int $values): void
    {
        $this->expectExceptionObject(InvalidConfiguration::because('Each limit of an archive is 1 or more.'));

        new Limits($archive, $entries, $entry, $total, $values);
    }

    /**
     * @return iterable<array{int, int, int, int, int}>
     */
    public static function noLimits(): iterable
    {
        yield [0, 1, 1, 1, 1];
        yield [1, 0, 1, 1, 1];
        yield [1, 1, 0, 1, 1];
        yield [1, 1, 1, 0, 1];
        yield [1, 1, 1, 1, 0];
    }

    /**
     * An archive of one byte, whose directory gives another size on 64 bits.
     */
    private static function zip64(int $size): string
    {
        $sum = crc32('x');
        $extra = pack('vvP', 1, 8, $size);
        $entry = "PK\x03\x04".pack('vvvvvVVVvv', 45, 0, 0, 0, 33, $sum, 1, 1, 4, 0).'a.mdx';
        $directory = "PK\x01\x02".pack('vvvvvvVVVvvvvvVV', 45, 45, 0, 0, 0, 33, $sum, 1, 0xFFFFFFFF, 4, \strlen($extra), 0, 0, 0, 0, 0).'a.md'.$extra;

        return $entry.$directory."PK\x05\x06".pack('vvvvVVv', 0, 0, 1, 1, \strlen($directory), \strlen($entry), 0);
    }

    /**
     * @return list<string>
     */
    private function temporaryFiles(): array
    {
        $files = glob(sys_get_temp_dir().'/phil-archive*');

        return false === $files ? [] : $files;
    }
}
