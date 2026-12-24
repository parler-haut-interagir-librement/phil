<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Infrastructure\Filesystem;

use Closure;
use DateTimeImmutable;
use Override;
use Phil\PrivacyBundle\Infrastructure\Filesystem\EncryptedExportArchive;
use Phil\PrivacyBundle\Infrastructure\Filesystem\SealedStream;
use Phil\PrivacyBundle\Tests\Unit\Infrastructure\Filesystem\Fixture\ArchiveFiles;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * How an export reaches its path, seen from the functions of the file system.
 */
#[CoversClass(EncryptedExportArchive::class)]
#[CoversClass(SealedStream::class)]
#[RunTestsInSeparateProcesses]
final class EncryptedExportArchiveWritingTest extends TestCase
{
    private const string A = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private string $directory;

    private int $umask;

    #[Override]
    protected function setUp(): void
    {
        require_once __DIR__.'/Fixture/functions.php';
        $this->directory = sys_get_temp_dir().'/phil-privacy-archive-'.bin2hex(random_bytes(4));
        $this->umask = umask();
    }

    #[Override]
    protected function tearDown(): void
    {
        ArchiveFiles::reset();
        umask($this->umask);
        new Filesystem()->remove($this->directory);
    }

    public function testAnExportIsPrivateBeforeItTakesItsPath(): void
    {
        umask(0);
        $seen = [];
        ArchiveFiles::$rename = static function (string $from, string $to) use (&$seen): null {
            $seen[] = [fileperms($from) & 0o777, \dirname($from) === realpath(\dirname($to)), str_ends_with($from, '.export')];

            return null;
        };

        $this->put();

        self::assertSame([[0o600, true, false]], $seen);
        self::assertSame('x', $this->archive()->get(self::A));
    }

    public function testAnExportCutShortIsRefusedAndLeavesNothing(): void
    {
        ArchiveFiles::$write = static fn (): int => 3;

        $this->assertRefused();
    }

    public function testAnExportThatCannotTakeItsPathIsRefusedAndLeavesNothing(): void
    {
        ArchiveFiles::$rename = static fn (): bool => false;

        $this->assertRefused();
    }

    public function testAStreamThatIsNotWrittenWholeIsRefusedAndLeavesNothing(): void
    {
        $failures = [
            'the file does not open' => static function (): void {
                ArchiveFiles::$open = static fn (): false => false;
            },
            'the disk is full' => static function (): void {
                ArchiveFiles::$append = static fn (string $bytes): ?int => str_starts_with($bytes, 'PHILEXP') ? 3 : null;
            },
            'the disk fills up at a chunk' => static function (): void {
                // The chunks after it are written: they must not hide it.
                ArchiveFiles::$append = static fn (string $bytes): ?int => \strlen($bytes) > SealedStream::CHUNK ? 3 : null;
            },
            'the disk fills up at the last chunk' => static function (): void {
                ArchiveFiles::$append = static fn (string $bytes): ?int => 18 === \strlen($bytes) ? 3 : null;
            },
            'the file does not close' => static function (): void {
                ArchiveFiles::$close = static fn (): bool => false;
            },
            'the file does not take its path' => static function (): void {
                ArchiveFiles::$rename = static fn (): bool => false;
            },
        ];

        foreach ($failures as $fail) {
            ArchiveFiles::reset();
            $fail();
            $this->assertRefused(fn () => $this->archive()->write(self::A, [str_repeat('a', SealedStream::CHUNK), 'b'], new DateTimeImmutable('2026-02-01T00:00:00Z')));
        }
    }

    public function testNothingIsWrittenElsewhereWhenTheDirectoryRefusesTheFile(): void
    {
        if (0 === posix_getuid()) {
            self::markTestSkipped('Root writes in any directory.');
        }

        mkdir($this->directory, 0o500);
        $written = [];
        ArchiveFiles::$write = static function (string $file) use (&$written): null {
            $written[] = $file;

            return null;
        };

        $this->assertRefused();
        self::assertSame([], $written);
    }

    public function testAStreamThatCannotBeOpenedReadsAsAbsent(): void
    {
        $this->put();
        ArchiveFiles::$open = static fn (): false => false;

        self::assertNull($this->archive()->read(self::A));
    }

    public function testAStreamIsPrivateBeforeItTakesItsPath(): void
    {
        umask(0);
        $seen = null;
        ArchiveFiles::$rename = static function (string $from) use (&$seen): null {
            $seen = fileperms($from) & 0o777;

            return null;
        };

        $this->archive()->write(self::A, ['x'], new DateTimeImmutable('2026-02-01T00:00:00Z'));

        self::assertSame(0o600, $seen);
    }

    /**
     * @param (Closure(): void)|null $write
     */
    private function assertRefused(?Closure $write = null): void
    {
        try {
            ($write ?? $this->put(...))();
            self::fail('An export that is not whole must not pass for written.');
        } catch (IOException $ioException) {
            self::assertSame(\sprintf('The export cannot be written in the directory "%s".', $this->directory), $ioException->getMessage());
        }

        self::assertSame(['.', '..'], scandir($this->directory));
    }

    private function put(): void
    {
        $this->archive()->put(self::A, 'x', new DateTimeImmutable('2026-02-01T00:00:00Z'));
    }

    private function archive(): EncryptedExportArchive
    {
        return new EncryptedExportArchive($this->directory, 'secret', new MockClock('2026-01-15T00:00:00Z'));
    }
}
