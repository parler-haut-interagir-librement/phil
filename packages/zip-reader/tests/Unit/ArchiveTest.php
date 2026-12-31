<?php

declare(strict_types=1);

namespace Phil\ZipReader\Tests\Unit;

use ArrayObject;
use Phil\ZipReader\Archive;
use Phil\ZipReader\Exception\ArchiveClosed;
use Phil\ZipReader\Exception\ArchiveProblem;
use Phil\ZipReader\Exception\ArchiveRefused;
use Phil\ZipReader\Limits;
use Phil\ZipReader\Tests\Support\RawEntry;
use Phil\ZipReader\Tests\Support\Zip;
use Phil\ZipReader\ZipReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Archive::class)]
#[CoversClass(ArchiveClosed::class)]
final class ArchiveTest extends TestCase
{
    public function testAFileIsReadWhole(): void
    {
        $large = random_bytes(200_000);
        $archive = new ZipReader()->openString(Zip::of(['large' => $large, 'empty' => '', '12' => 'twelve']));

        self::assertSame($large, $archive->read('large'));
        self::assertSame('', $archive->read('empty'));
        self::assertSame('twelve', $archive->read('12'));
    }

    public function testAFileIsReadInPieces(): void
    {
        $large = random_bytes(200_000);
        $chunks = iterator_to_array(new ZipReader()->openString(Zip::of(['large' => $large]))->chunks('large'), false);

        self::assertGreaterThan(1, \count($chunks));
        self::assertSame($large, implode('', $chunks));
    }

    public function testAMissingFileIsRefusedBeforeTheFirstPiece(): void
    {
        $archive = new ZipReader()->openString(Zip::of(['a' => 'a']));

        try {
            $archive->chunks('b');
            self::fail('The file is read.');
        } catch (ArchiveRefused $archiveRefused) {
            self::assertSame(ArchiveProblem::MissingEntry, $archiveRefused->reason);
            self::assertSame('b', $archiveRefused->entry);
        }
    }

    public function testAFilePastTheLimitOfItsReadingIsRefusedAndNotCounted(): void
    {
        $archive = new ZipReader(new Limits(readBytes: 60))->openString(Zip::of(['a' => str_repeat('a', 60)]));

        try {
            $archive->read('a', 59);
            self::fail('The file is read.');
        } catch (ArchiveRefused $archiveRefused) {
            self::assertSame(ArchiveProblem::EntryTooLarge, $archiveRefused->reason);
            self::assertSame(59, $archiveRefused->limit);
        }

        self::assertSame(60, \strlen($archive->read('a', 60)));
    }

    public function testAFileReadTwiceIsCountedTwice(): void
    {
        $archive = new ZipReader(new Limits(readBytes: 120))->openString(Zip::of(['a' => str_repeat('a', 60)]));
        $archive->read('a');
        $archive->read('a');

        try {
            $archive->read('a');
            self::fail('The file is read.');
        } catch (ArchiveRefused $archiveRefused) {
            self::assertSame(ArchiveProblem::TooManyBytesRead, $archiveRefused->reason);
            self::assertSame(120, $archiveRefused->limit);
        }
    }

    public function testAFileLargerThanItsHeaderSaysIsRefused(): void
    {
        $this->assertCorrupt(Zip::patched(Zip::stored('a.txt', str_repeat('a', 100)), 24, 10));
    }

    public function testAFileSmallerThanItsHeaderSaysIsRefused(): void
    {
        $this->assertCorrupt(Zip::patched(Zip::stored('a.txt', str_repeat('a', 100)), 24, 200));
    }

    public function testAChecksumThatDoesNotMatchIsRefused(): void
    {
        $this->assertCorrupt(Zip::patched(Zip::stored('a.txt', str_repeat('a', 100)), 16, 1));
    }

    public function testBrokenDataIsRefusedWithoutAWarning(): void
    {
        $archive = Zip::stored('a.txt', str_repeat('a', 100));
        $this->assertCorrupt(substr_replace($archive, 'b', (int) strpos($archive, str_repeat('a', 100)) + 50, 1));
    }

    public function testABombThatHidesItsSizeStopsAtTheFirstPiece(): void
    {
        // 64 MiB behind an entry that says 10 bytes, so that no limit refuses it before it is read.
        $bomb = (string) gzdeflate(str_repeat("\0", 64 * 1024 * 1024));
        $archive = new ZipReader()->openString(Zip::raw([new RawEntry('a', 'ten bytes.', $bomb, method: 8)]));
        unset($bomb);
        memory_reset_peak_usage();
        $before = memory_get_usage();

        try {
            $archive->read('a');
            self::fail('The file is read.');
        } catch (ArchiveRefused $archiveRefused) {
            self::assertSame(ArchiveProblem::Corrupt, $archiveRefused->reason);
        }

        self::assertLessThan(1024 * 1024, memory_get_peak_usage() - $before);
    }

    public function testDataThatCannotBeUncompressedIsRefused(): void
    {
        $data = (string) gzdeflate(random_bytes(2000));

        foreach ([
            'cut' => new RawEntry('a.txt', str_repeat('a', 2000), substr($data, 0, 1000), method: 8),
            'damaged' => new RawEntry('a.txt', str_repeat('a', 2000), str_repeat("\xFF", 1000), method: 8),
            'unknown method' => new RawEntry('a.txt', 'Hello', method: 97),
        ] as $case => $entry) {
            try {
                new ZipReader()->openString(Zip::raw([$entry]))->read('a.txt');
                self::fail($case.' is read.');
            } catch (ArchiveRefused $archiveRefused) {
                self::assertSame(ArchiveProblem::Corrupt, $archiveRefused->reason, $case);
            }
        }
    }

    public function testTheErrorHandlerOfTheApplicationIsLeftInPlace(): void
    {
        $seen = new ArrayObject();
        set_error_handler(static function (int $level, string $message) use ($seen): bool {
            $seen->append($message);

            return true;
        });

        try {
            $archive = Zip::stored('a.txt', str_repeat('a', 100));
            $this->assertCorrupt(substr_replace($archive, 'b', (int) strpos($archive, str_repeat('a', 100)) + 50, 1));
            self::assertCount(0, $seen);
            trigger_error('Seen.', \E_USER_WARNING);
            self::assertSame(['Seen.'], $seen->getArrayCopy());
        } finally {
            restore_error_handler();
        }
    }

    public function testAClosedArchiveIsNotRead(): void
    {
        $archive = new ZipReader()->openString(Zip::of(['a' => 'a']));
        $archive->close();
        $archive->close();

        $this->expectExceptionObject(new ArchiveClosed());
        $this->expectExceptionMessageIsOrContains('The archive is closed.');

        $archive->read('a');
    }

    public function testAnArchiveClosedBetweenTwoPiecesStopsTheReading(): void
    {
        $archive = new ZipReader()->openString(Zip::of(['a' => random_bytes(200_000)]));
        $chunks = $archive->chunks('a');
        self::assertNotSame('', $chunks->current());
        $archive->close();

        $this->expectException(ArchiveClosed::class);

        $chunks->next();
    }

    private function assertCorrupt(string $contents): void
    {
        try {
            new ZipReader()->openString($contents)->read('a.txt');
            self::fail('The file is read.');
        } catch (ArchiveRefused $archiveRefused) {
            // libzip compares the two headers of an entry in some versions, and then refuses the whole archive.
            self::assertContains($archiveRefused->reason, [ArchiveProblem::Corrupt, ArchiveProblem::NotZip]);
        }
    }
}
