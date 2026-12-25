<?php

declare(strict_types=1);

namespace Phil\Backup\Tests\Unit\Media;

use Closure;
use Phil\Backup\Exception\BackupFailed;
use Phil\Backup\Media\TarEntry;
use Phil\Backup\Media\TarReader;
use Phil\Backup\Media\TarWriter;
use Phil\Backup\Tests\Unit\Fixture\ChangingArchive;
use Phil\Backup\Tests\Unit\Fixture\Closings;
use Phil\Backup\Tests\Unit\Fixture\Files;
use Phil\Backup\Tests\Unit\Fixture\FullDisk;
use Phil\Backup\Tests\Unit\Fixture\LyingFile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../Fixture/fclose.php';

/**
 * The ustar archives: what is written is read back, and what the reader does not expect is refused.
 */
#[CoversClass(TarWriter::class)]
#[CoversClass(TarReader::class)]
#[CoversClass(TarEntry::class)]
final class TarTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = Files::directory();
    }

    protected function tearDown(): void
    {
        Files::remove($this->directory);
    }

    public function testEntriesAreReadBackAsWritten(): void
    {
        $long = str_repeat('d', 120).'/'.str_repeat('f', 90).'.jpg';
        file_put_contents($this->directory.'/a', 'first');
        file_put_contents($this->directory.'/b', str_repeat('x', 512));
        file_put_contents($this->directory.'/c', '');

        $writer = TarWriter::create($this->directory.'/archive.tar');
        $writer->addDirectory('uploads/', 0o755, 1_700_000_000);
        $writer->addFile('uploads/a.txt', $this->directory.'/a', 0o100644, 1_700_000_001);
        $writer->addFile('uploads/b.bin', $this->directory.'/b', 0o640, 1_700_000_002);
        $writer->addFile($long, $this->directory.'/c', 0o600, 1_700_000_003);
        $writer->addDirectory(str_repeat('e', 150).'/'.str_repeat('g', 98), 0o700, 1_700_000_004);
        $writer->close();

        self::assertSame(0o600, fileperms($this->directory.'/archive.tar') & 0o777);
        self::assertSame(512 * (1 + 2 + 2 + 1 + 1 + 2), filesize($this->directory.'/archive.tar'), 'Headers, content padded to 512 bytes, two end blocks.');

        $entries = [];
        $contents = [];
        new TarReader($this->directory.'/archive.tar')->read(function (TarEntry $entry, Closure $copy) use (&$entries, &$contents): void {
            $entries[] = [$entry->name, $entry->directory, $entry->mode, $entry->size, $entry->modified];

            if (!$entry->directory && 'uploads/b.bin' !== $entry->name) {
                $copy($this->directory.'/out');
                $contents[$entry->name] = file_get_contents($this->directory.'/out');
            }
        });

        self::assertSame([
            ['uploads/', true, 0o755, 0, 1_700_000_000],
            ['uploads/a.txt', false, 0o644, 5, 1_700_000_001],
            ['uploads/b.bin', false, 0o640, 512, 1_700_000_002],
            [$long, false, 0o600, 0, 1_700_000_003],
            [str_repeat('e', 150).'/'.str_repeat('g', 98).'/', true, 0o700, 0, 1_700_000_004],
        ], $entries);
        self::assertSame(['uploads/a.txt' => 'first', $long => ''], $contents, 'Content left unread is skipped.');

        $header = (string) file_get_contents($this->directory.'/archive.tar', length: 512);
        self::assertSame("ustar\x0000", substr($header, 257, 8));
        self::assertSame("0000755\0", substr($header, 100, 8));
        self::assertSame('5', $header[156]);
    }

    public function testAnArchiveIsReadAgainFromItsStart(): void
    {
        $writer = TarWriter::create($this->directory.'/archive.tar');
        $writer->addDirectory('uploads', 0o755, 0);
        $writer->close();

        $reader = new TarReader($this->directory.'/archive.tar');
        $names = [];

        foreach (['first', 'second'] as $reading) {
            $reader->read(static function (TarEntry $entry) use ($reading, &$names): void {
                $names[] = [$reading, $entry->name];
            });
        }

        self::assertSame([['first', 'uploads/'], ['second', 'uploads/']], $names);
    }

    public function testEveryFieldIsReadAtItsPlace(): void
    {
        $hundred = str_repeat('h', 100);
        $prefix = str_repeat('p', 155);
        file_put_contents($this->directory.'/a', str_repeat('a', 700));
        file_put_contents($this->directory.'/b', 'bbbbb');

        $writer = TarWriter::create($this->directory.'/archive.tar');
        $writer->addFile('a', $this->directory.'/a', 0o1755, 1_700_000_000);
        $writer->addFile($hundred, $this->directory.'/b', 0o751, 1_700_000_001);
        $writer->addDirectory($prefix.'/d', 0o700, 1_700_000_002);
        $writer->close();

        $archive = (string) file_get_contents($this->directory.'/archive.tar');

        self::assertSame([['a', false, 0o755, 700, 1_700_000_000, 'aaaa'], [$hundred, false, 0o751, 5, 1_700_000_001, 'bbbb'], [$prefix.'/d/', true, 0o700, 0, 1_700_000_002, null]], $this->entries($archive), 'A file of 700 bytes is padded to the next block; the sticky bit is dropped.');

        foreach ([
            'a checksum of eight digits' => [148, 8, null],
            'a mode of eight digits' => [100, 8, '00001755'],
            'a size of twelve digits' => [124, 12, '000000001274'],
            'a time of twelve digits' => [136, 12, '014524770400'],
        ] as $case => [$offset, $length, $field]) {
            $altered = null === $field ? $this->resum($archive, '%08o') : $this->resum(substr_replace($archive, $field, $offset, $length));
            $entries = $this->entries($altered);
            self::assertSame(['a', 700, 1_700_000_000], [$entries[0][0], $entries[0][3], $entries[0][4]], $case);
            self::assertSame(100 === $offset ? 0o1755 : 0o755, $entries[0][2], $case);
        }

        $padded = $this->entries($this->resum(substr_replace($archive, 'x', 512 * 5 + 500, 1), at: 512 * 5));
        self::assertSame($prefix.'/d/', $padded[2][0], 'The padding after the prefix is not part of it.');

        $this->expectException(BackupFailed::class);
        $this->expectExceptionMessageIsOrContains('is damaged.');
        $this->entries($this->resum(substr_replace($archive, "000644\n\0", 100, 8)));
    }

    public function testAPathWithALineFeedIsSplitWhole(): void
    {
        $writer = TarWriter::create($this->directory.'/archive.tar');
        $writer->addDirectory(str_repeat('p', 10)."\n/".str_repeat('n', 95), 0o755, 0);
        $writer->close();

        self::assertSame([[str_repeat('p', 10)."\n/".str_repeat('n', 95).'/', true, 0o755, 0, 0, null]], $this->entries((string) file_get_contents($this->directory.'/archive.tar')));

        $writer = TarWriter::create($this->directory.'/other.tar');
        $this->expectException(BackupFailed::class);
        $this->expectExceptionMessageIsOrContains('is too long for a tar archive.');
        $writer->addFile(str_repeat('p', 10).'/'.str_repeat('n', 100)."\n", $this->directory.'/archive.tar', 0o644, 0);
    }

    public function testAPathThatCannotBeSplitIsRefused(): void
    {
        $writer = TarWriter::create($this->directory.'/archive.tar');

        foreach ([str_repeat('n', 101), str_repeat('p', 156).'/name', 'dir/'.str_repeat('n', 101)] as $path) {
            try {
                $writer->addDirectory($path, 0o755, 0);
                self::fail($path);
            } catch (BackupFailed $backupFailed) {
                self::assertSame(\sprintf('The media path %s/ is too long for a tar archive.', $path), $backupFailed->getMessage());
            }
        }

        $writer->addDirectory(str_repeat('p', 155).'/'.str_repeat('n', 99), 0o755, 0);
        $writer->close();
        self::assertSame(1536, filesize($this->directory.'/archive.tar'));
    }

    public function testAFileThatChangesOrIsTooLargeIsRefused(): void
    {
        LyingFile::register();
        $writer = TarWriter::create($this->directory.'/archive.tar');

        foreach ([
            'lying://10/short' => 'The media file lying://10/short changed while it was archived.',
            'lying://8589934592/x' => 'The media file lying://8589934592/x is too large for a tar archive: 8 GiB or more.',
        ] as $source => $message) {
            try {
                $writer->addFile('a', $source, 0o644, 0);
                self::fail($message);
            } catch (BackupFailed $backupFailed) {
                self::assertSame($message, $backupFailed->getMessage());
            }
        }

        $writer = TarWriter::create($this->directory.'/largest.tar');

        try {
            $writer->addFile('largest', 'lying://8589934591/', 0o644, 0);
            self::fail('The largest size the header holds is written, then the content is missing.');
        } catch (BackupFailed $backupFailed) {
            self::assertSame('The media file lying://8589934591/ changed while it was archived.', $backupFailed->getMessage());
        }

        $writer->close();
        self::assertSame("77777777777\0", substr((string) file_get_contents($this->directory.'/largest.tar'), 124, 12));
    }

    public function testAnArchiveIsPrivateFromItsFirstByteAndAppearsWholeWhenClosed(): void
    {
        file_put_contents($this->directory.'/archive.tar', 'an archive of yesterday');
        $writer = TarWriter::create($this->directory.'/archive.tar');
        $writer->addDirectory('uploads/', 0o755, 0);

        $temporaries = Files::glob($this->directory.'/.phil-tar-*');

        self::assertCount(1, $temporaries);
        self::assertSame('an archive of yesterday', file_get_contents($this->directory.'/archive.tar'), 'The path keeps its file until the archive is closed.');

        if ('Windows' !== \PHP_OS_FAMILY) {
            self::assertSame(0o600, fileperms($temporaries[0]) & 0o777);
        }

        $writer->close();
        $writer->discard();

        self::assertSame([], Files::glob($this->directory.'/.phil-tar-*'));
        self::assertSame(512 * 3, filesize($this->directory.'/archive.tar'));
    }

    public function testAnArchiveGivenUpOrNeverClosedLeavesNothing(): void
    {
        $writer = TarWriter::create($this->directory.'/discarded.tar');
        $writer->addDirectory('uploads/', 0o755, 0);
        $writer->discard();
        $writer->discard();

        self::assertSame([], Files::entries($this->directory));

        $writer = TarWriter::create($this->directory.'/forgotten.tar');
        $writer->addDirectory('uploads/', 0o755, 0);
        self::assertCount(1, Files::glob($this->directory.'/.phil-tar-*'));
        unset($writer);

        self::assertSame([], Files::entries($this->directory));
    }

    #[RunInSeparateProcess]
    public function testAnArchiveWhoseLastBytesAreLostLeavesTheOneOfYesterday(): void
    {
        file_put_contents($this->directory.'/archive.tar', 'an archive of yesterday');
        $writer = TarWriter::create($this->directory.'/archive.tar');
        Closings::$refused = true;

        try {
            $writer->close();
            self::fail('The disk is full.');
        } catch (BackupFailed $backupFailed) {
            self::assertSame(\sprintf('The archive %s/archive.tar cannot be written.', $this->directory), $backupFailed->getMessage());
        } finally {
            Closings::$refused = false;
        }

        $writer->discard();

        self::assertSame(['archive.tar'], Files::entries($this->directory));
        self::assertSame('an archive of yesterday', file_get_contents($this->directory.'/archive.tar'));
    }

    public function testAnArchiveThatCannotTakeItsPathIsRemoved(): void
    {
        mkdir($this->directory.'/taken.tar');
        touch($this->directory.'/taken.tar/inside');
        $writer = TarWriter::create($this->directory.'/taken.tar');

        try {
            $writer->close();
            self::fail('A directory holds the path.');
        } catch (BackupFailed $backupFailed) {
            self::assertSame(\sprintf('The archive %s/taken.tar cannot be written.', $this->directory), $backupFailed->getMessage());
        }

        self::assertSame([], Files::glob($this->directory.'/.phil-tar-*'));
        self::assertDirectoryExists($this->directory.'/taken.tar');
    }

    public function testAnArchiveIsNeverWrittenOutsideItsDirectory(): void
    {
        if ('Windows' === \PHP_OS_FAMILY || 0 === fileowner($this->directory)) {
            self::markTestSkipped('The directory is not locked against this user.');
        }

        $fallback = (string) realpath(sys_get_temp_dir());
        $before = Files::glob($fallback.'/.phil-tar-*');
        mkdir($this->directory.'/locked', 0o500);

        try {
            TarWriter::create($this->directory.'/locked/archive.tar');
            self::fail('The directory is locked.');
        } catch (BackupFailed $backupFailed) {
            self::assertSame(\sprintf('The archive %s/locked/archive.tar cannot be written.', $this->directory), $backupFailed->getMessage());
        }

        self::assertSame($before, Files::glob($fallback.'/.phil-tar-*'), 'The file tempnam() falls back to elsewhere is removed.');
    }

    public function testAnArchiveThatCannotBeWrittenOrReadIsNamed(): void
    {
        try {
            TarWriter::create($this->directory.'/no/archive.tar');
            self::fail('No directory.');
        } catch (BackupFailed $backupFailed) {
            self::assertSame(\sprintf('The archive %s/no/archive.tar cannot be written.', $this->directory), $backupFailed->getMessage());
        }

        $this->expectException(BackupFailed::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The archive %s/missing.tar cannot be read.', $this->directory));
        new TarReader($this->directory.'/missing.tar')->read(static function (): void {});
    }

    public function testADamagedArchiveIsRefused(): void
    {
        file_put_contents($this->directory.'/a', str_repeat('y', 700));
        $writer = TarWriter::create($this->directory.'/archive.tar');
        $writer->addFile('uploads/a', $this->directory.'/a', 0o644, 0);
        $writer->close();

        $archive = (string) file_get_contents($this->directory.'/archive.tar');
        $damaged = 'The archive '.$this->directory.'/altered.tar is damaged.';
        $short = 'The archive '.$this->directory.'/altered.tar is cut short.';

        foreach ([
            'a flipped name' => [substr_replace($archive, 'X', 0, 1), $damaged],
            'another magic' => [substr_replace($archive, 'gnutar', 257, 6), $damaged],
            'a size that is not octal' => [$this->resum(substr_replace($archive, '0000000009', 124, 10)), $damaged],
            'an empty checksum' => [substr_replace($archive, str_repeat(' ', 8), 148, 8), $damaged],
            'a symbolic link' => [$this->resum(substr_replace($archive, '2', 156, 1)), 'The archive '.$this->directory.'/altered.tar holds uploads/a, which is neither a directory nor a regular file.'],
            'a device with a prefix' => [$this->resum(substr_replace(substr_replace($archive, '3', 156, 1), 'dev', 345, 3)), 'The archive '.$this->directory.'/altered.tar holds dev/uploads/a, which is neither a directory nor a regular file.'],
            'no end block' => [substr($archive, 0, 512 * 3), $short],
            'a cut content' => [substr($archive, 0, 512 + 100), $short],
            'a cut header' => [substr($archive, 0, 300), $short],
            'nothing' => ['', $short],
        ] as $case => [$content, $message]) {
            file_put_contents($this->directory.'/altered.tar', $content);

            try {
                new TarReader($this->directory.'/altered.tar')->read(function (TarEntry $entry, Closure $copy): void {
                    $copy($this->directory.'/out');
                });
                self::fail($case);
            } catch (BackupFailed $backupFailed) {
                self::assertSame($message, $backupFailed->getMessage(), $case);
            }
        }

        file_put_contents($this->directory.'/altered.tar', $this->resum(substr_replace($archive, "\0", 156, 1)));
        $types = [];
        new TarReader($this->directory.'/altered.tar')->read(static function (TarEntry $entry) use (&$types): void {
            $types[] = $entry->directory;
        });
        self::assertSame([false], $types, 'A NUL type is a regular file, as in old archives.');
    }

    public function testTheEndBlockIsTwoEmptyBlocksAndOnlyPaddingFollows(): void
    {
        file_put_contents($this->directory.'/a', str_repeat('y', 700));
        $writer = TarWriter::create($this->directory.'/archive.tar');
        $writer->addFile('uploads/a', $this->directory.'/a', 0o644, 0);
        $writer->close();

        $archive = (string) file_get_contents($this->directory.'/archive.tar');
        $entries = substr($archive, 0, -1024);
        $empty = str_repeat("\0", 512);
        self::assertSame($entries.$empty.$empty, $archive, 'The writer ends with two empty blocks.');

        foreach ([
            'one empty block, then nothing' => [$entries.$empty, false],
            'one empty block and part of a second' => [$entries.$empty.str_repeat("\0", 511), false],
            'one empty block, then a header' => [$entries.$empty.$entries, false],
            'one empty block, then another block' => [$entries.$empty.str_repeat('x', 512), false],
            'two empty blocks' => [$entries.$empty.$empty, true],
            'two empty blocks padded to the record' => [$entries.$empty.$empty.str_repeat("\0", 10240 - 1024), true],
            'two empty blocks padded past the record' => [$entries.$empty.$empty.str_repeat("\0", 10240 - 1024 + 1), false],
            'two empty blocks, then data' => [$entries.$empty.$empty."\0\0x", false],
            'two empty blocks padded to the record, then data' => [$entries.$empty.$empty.str_repeat("\0", 10240 - 1024).'x', false],
        ] as $case => [$content, $complete]) {
            file_put_contents($this->directory.'/ended.tar', $content);
            $names = [];

            try {
                new TarReader($this->directory.'/ended.tar')->read(static function (TarEntry $entry) use (&$names): void {
                    $names[] = $entry->name;
                });
                self::assertTrue($complete, $case);
                self::assertSame(['uploads/a'], $names, $case);
            } catch (BackupFailed $backupFailed) {
                self::assertFalse($complete, $case);
                self::assertSame('The archive '.$this->directory.'/ended.tar is damaged.', $backupFailed->getMessage(), $case);
            }
        }
    }

    public function testEachFileGivesTheDigestOfWhatWasWrittenAndReadsItBack(): void
    {
        LyingFile::register();
        file_put_contents($this->directory.'/a', 'first');
        file_put_contents($this->directory.'/b', str_repeat('x', 700));
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        fwrite($stream, 'streamed');
        rewind($stream);

        $writer = TarWriter::create($this->directory.'/archive.tar');
        self::assertSame(hash('sha256', 'first'), $writer->addFile('a', $this->directory.'/a', 0o644, 0));
        self::assertSame(hash('sha256', str_repeat('x', 700)), $writer->addFile('b', $this->directory.'/b', 0o644, 0));
        self::assertSame(hash('sha256', 'abc'), $writer->addFile('lying', 'lying://3/abcdef', 0o644, 0), 'No more than the size the header holds.');
        self::assertSame(hash('sha256', 'streamed'), $writer->addStream('streamed', $stream, 'the stream', 0o600, 0));
        self::assertFalse(\is_resource($stream), 'The stream is closed once added.');
        $writer->close();

        $read = [];
        new TarReader($this->directory.'/archive.tar')->read(static function (TarEntry $entry, Closure $copy, Closure $digest) use (&$read): void {
            if ('a' === $entry->name) {
                $into = fopen('php://memory', 'w+');
                self::assertIsResource($into);
                $copy($into);
                rewind($into);
                $read[$entry->name] = stream_get_contents($into);
                self::assertTrue(\is_resource($into), 'A stream copied into is left open.');
            } else {
                $read[$entry->name] = $digest();
            }
        });

        self::assertSame(['a' => 'first', 'b' => hash('sha256', str_repeat('x', 700)), 'lying' => hash('sha256', 'abc'), 'streamed' => hash('sha256', 'streamed')], $read);
    }

    public function testAFileGoneBeforeItIsOpenedIsLeftOutAndOneThatCannotBeReadFails(): void
    {
        file_put_contents($this->directory.'/locked', 'locked');
        chmod($this->directory.'/locked', 0o000);

        if (is_readable($this->directory.'/locked')) {
            self::markTestSkipped('This user reads every file.');
        }

        $writer = TarWriter::create($this->directory.'/archive.tar');
        self::assertNull($writer->addFile('gone', $this->directory.'/missing', 0o644, 0));

        try {
            $writer->addFile('locked', $this->directory.'/locked', 0o644, 0);
            self::fail('A file still there that cannot be read fails the archive.');
        } catch (BackupFailed $backupFailed) {
            self::assertSame(\sprintf('The media file %s/locked is there but cannot be read.', $this->directory), $backupFailed->getMessage());
        }

        $writer->close();
        self::assertSame(1024, filesize($this->directory.'/archive.tar'), 'Nothing of either file is written.');
    }

    public function testACopyThatCannotBeWrittenIsNamed(): void
    {
        file_put_contents($this->directory.'/a', 'a');
        $writer = TarWriter::create($this->directory.'/archive.tar');
        $writer->addFile('a', $this->directory.'/a', 0o644, 0);
        $writer->close();

        $this->expectException(BackupFailed::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The media file %s/no/a cannot be written.', $this->directory));
        new TarReader($this->directory.'/archive.tar')->read(function (TarEntry $entry, Closure $copy): void {
            $copy($this->directory.'/no/a');
        });
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function testACopyTheDiskDoesNotTakeWholeFails(bool $opened): void
    {
        $archive = $this->archiveOf(700);
        $copied = 0;
        $copyTo = static function (int $room) use ($archive, $opened, &$copied): void {
            new TarReader($archive)->read(static function (TarEntry $entry, Closure $copy) use ($room, $opened, &$copied): void {
                $target = $opened ? fopen(FullDisk::with($room), 'w') : FullDisk::with($room);
                self::assertNotFalse($target);
                $copy($target);
                ++$copied;
            });
        };

        $copyTo(700);
        self::assertSame(1, $copied);

        try {
            $copyTo(699);
            self::fail('A byte is missing.');
        } catch (BackupFailed $backupFailed) {
            self::assertSame(\sprintf('A content of the archive %s was not copied whole: the archive is cut short, or the disk is full.', $archive), $backupFailed->getMessage());
        }

        self::assertSame(1, $copied);
    }

    public function testAContentAnnouncedLongerThanTheArchiveIsRefusedBeforeItIsGiven(): void
    {
        $content = (string) file_get_contents($this->archiveOf(700));
        file_put_contents($this->directory.'/altered.tar', $this->resum(substr_replace($content, \sprintf('%011o', \strlen($content) - 511), 124, 11)));

        try {
            new TarReader($this->directory.'/altered.tar')->read(static function (): never {
                self::fail('The entry was given.');
            });
            self::fail('The content is longer than the archive.');
        } catch (BackupFailed $backupFailed) {
            self::assertSame(\sprintf('The archive %s/altered.tar is cut short.', $this->directory), $backupFailed->getMessage());
        }

        // To the last byte of the archive, the entry is given; what is missing is the next header.
        file_put_contents($this->directory.'/altered.tar', $this->resum(substr_replace($content, \sprintf('%011o', \strlen($content) - 512), 124, 11)));

        $sizes = [];

        try {
            new TarReader($this->directory.'/altered.tar')->read(static function (TarEntry $entry) use (&$sizes): void {
                $sizes[] = $entry->size;
            });
            self::fail('The archive has no end.');
        } catch (BackupFailed) {
            self::assertSame([\strlen($content) - 512], $sizes);
        }
    }

    public function testADigestOfAContentCutShortMeanwhileFails(): void
    {
        $content = (string) file_get_contents($this->archiveOf(700));
        $archive = ChangingArchive::of($content);
        $reader = new TarReader($archive);
        $digests = [];
        $visitor = static function (TarEntry $entry, Closure $copy, Closure $digest) use (&$digests): void {
            $digests[] = $digest();
        };
        $reader->read($visitor);
        ChangingArchive::$rewound = substr($content, 0, 512 + 699);

        try {
            $reader->read($visitor);
            self::fail('A byte is missing.');
        } catch (BackupFailed $backupFailed) {
            self::assertSame(\sprintf('The archive %s is cut short.', $archive), $backupFailed->getMessage());
        }

        self::assertSame([hash('sha256', str_repeat('y', 700))], $digests);
    }

    private function archiveOf(int $size): string
    {
        file_put_contents($this->directory.'/a', str_repeat('y', $size));
        $writer = TarWriter::create($this->directory.'/archive.tar');
        $writer->addFile('uploads/a', $this->directory.'/a', 0o644, 0);
        $writer->close();

        return $this->directory.'/archive.tar';
    }

    /**
     * The archive with the checksum of the header at the offset computed again, written in the format given.
     */
    private function resum(string $archive, string $format = "%06o\0 ", int $at = 0): string
    {
        $header = substr_replace(substr($archive, $at, 512), '        ', 148, 8);

        return substr_replace($archive, \sprintf($format, array_sum(array_map(\ord(...), str_split($header)))), $at + 148, 8);
    }

    /**
     * The entries of the archive, with the first four bytes of each file.
     *
     * @return list<array{string, bool, int, int, int, ?string}>
     */
    private function entries(string $archive): array
    {
        file_put_contents($this->directory.'/read.tar', $archive);
        $entries = [];
        new TarReader($this->directory.'/read.tar')->read(function (TarEntry $entry, Closure $copy) use (&$entries): void {
            $content = null;

            if (!$entry->directory) {
                $copy($this->directory.'/out');
                $content = substr((string) file_get_contents($this->directory.'/out'), 0, 4);
            }

            $entries[] = [$entry->name, $entry->directory, $entry->mode, $entry->size, $entry->modified, $content];
        });

        return $entries;
    }
}
