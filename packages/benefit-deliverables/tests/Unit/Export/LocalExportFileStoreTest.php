<?php

declare(strict_types=1);

namespace Phil\BenefitDeliverables\Tests\Unit\Export;

use DateTimeImmutable;
use Phil\BenefitDeliverables\Exception\ExportRefused;
use Phil\BenefitDeliverables\Exception\InvalidDeliverable;
use Phil\BenefitDeliverables\Export\LocalExportFileStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(LocalExportFileStore::class)]
#[CoversClass(ExportRefused::class)]
final class LocalExportFileStoreTest extends TestCase
{
    private const string ID = '0123456789abcdef0123456789abcdef';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-benefit-deliverables-'.bin2hex(random_bytes(4));
        mkdir($this->directory, 0o700);
    }

    protected function tearDown(): void
    {
        chmod($this->directory, 0o700);
        $files = glob($this->directory.'/*');

        foreach (false === $files ? [] : $files as $file) {
            unlink($file);
        }

        rmdir($this->directory);
    }

    public function testAFileIsWrittenReadAndErased(): void
    {
        $store = new LocalExportFileStore($this->directory.'/');
        $store->write(self::ID, static function (mixed $stream): void {
            fwrite($stream, "name,city\n");
        });

        self::assertSame([$this->directory.'/'.self::ID.'.csv'], glob($this->directory.'/*'));
        self::assertSame(0o600, fileperms($this->directory.'/'.self::ID.'.csv') & 0o777);
        $stream = $store->open(self::ID);
        self::assertIsResource($stream);
        self::assertSame("name,city\n", stream_get_contents($stream));
        fclose($stream);

        $store->delete(self::ID);
        $store->delete(self::ID);
        self::assertNull($store->open(self::ID));
        self::assertSame([], glob($this->directory.'/*'));
    }

    public function testAFailedWriteLeavesNoFile(): void
    {
        $store = new LocalExportFileStore($this->directory);

        try {
            $store->write(self::ID, static function (mixed $stream): never {
                fwrite($stream, 'half');

                throw new RuntimeException('The writer failed.');
            });
            self::fail('The write succeeded.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The writer failed.', $runtimeException->getMessage());
        }

        self::assertSame([], glob($this->directory.'/*'));
        self::assertNull($store->open(self::ID));
    }

    public function testAMissingDirectoryIsRefused(): void
    {
        $this->expectException(ExportRefused::class);
        $this->expectExceptionMessageIsOrContains('is not a writable directory.');

        new LocalExportFileStore($this->directory.'/missing')->write(self::ID, static function (): void {});
    }

    public function testADirectoryNotWritableIsRefused(): void
    {
        chmod($this->directory, 0o500);

        $this->expectException(ExportRefused::class);
        $this->expectExceptionMessageIsOrContains('is not a writable directory.');

        new LocalExportFileStore($this->directory)->write(self::ID, static function (): void {});
    }

    public function testTheTemporaryFileIsClosedWhenTheWriterFails(): void
    {
        $opened = null;

        try {
            new LocalExportFileStore($this->directory)->write(self::ID, static function (mixed $stream) use (&$opened): never {
                $opened = $stream;

                throw new RuntimeException('The writer failed.');
            });
            self::fail('The write succeeded.');
        } catch (RuntimeException) {
        }

        self::assertNotNull($opened);
        self::assertFalse(\is_resource($opened));
    }

    public function testAFileThatCannotBePutInPlaceIsRefused(): void
    {
        // A directory in the place of the file: the rename fails.
        mkdir($this->directory.'/'.self::ID.'.csv');
        set_error_handler(static fn (): bool => true);

        try {
            new LocalExportFileStore($this->directory)->write(self::ID, static function (mixed $stream): void {
                fwrite($stream, 'rows');
            });
            self::fail('The write succeeded.');
        } catch (ExportRefused $exportRefused) {
            self::assertStringContainsString('the file could not be put in place.', $exportRefused->getMessage());
        } finally {
            restore_error_handler();
            rmdir($this->directory.'/'.self::ID.'.csv');
        }

        self::assertSame([], glob($this->directory.'/*'));
    }

    public function testAFileThatCannotBeErasedIsRefused(): void
    {
        $store = new LocalExportFileStore($this->directory);
        $store->write(self::ID, static function (mixed $stream): void {
            fwrite($stream, 'rows');
        });
        chmod($this->directory, 0o500);
        set_error_handler(static fn (): bool => true);

        try {
            $store->delete(self::ID);
            self::fail('The erasure succeeded.');
        } catch (ExportRefused $exportRefused) {
            self::assertStringContainsString('the file could not be erased.', $exportRefused->getMessage());
        } finally {
            restore_error_handler();
        }

        self::assertFileExists($this->directory.'/'.self::ID.'.csv');
    }

    public function testTheTemporaryFileIsNamedAfterItsExport(): void
    {
        $names = [];
        new LocalExportFileStore($this->directory)->write(self::ID, function (mixed $stream) use (&$names): void {
            $names = $this->names();
        });

        self::assertCount(1, $names);
        self::assertMatchesRegularExpression('/^'.self::ID.'\.[A-Za-z0-9]+$/D', $names[0]);
    }

    public function testTheFilesAndLeftoversWrittenBeforeAMomentAreErased(): void
    {
        $now = time();
        $other = '01234567-89ab-cdef-0123-456789abcdef';
        $old = [self::ID.'.csv', self::ID.'.QwE456', $other.'.AbC123', 'export-XyZ789'];
        $kept = [$other.'.csv', 'notes.txt', self::ID.'.csv.bak', 'export-', 'export.XyZ789', 'fedcba9876543210fedcba9876543210.csv'];

        foreach ([...$old, ...$kept] as $name) {
            touch($this->directory.'/'.$name, $now - 100);
        }

        touch($this->directory.'/'.$other.'.csv', $now - 10);
        touch($this->directory.'/fedcba9876543210fedcba9876543210.csv', $now - 11);

        $erased = new LocalExportFileStore($this->directory)->eraseWrittenBefore(new DateTimeImmutable('@'.($now - 11)), 10);

        self::assertSame([0, 1], array_keys($erased));
        sort($erased);
        self::assertSame([$other, self::ID], $erased);
        sort($kept);
        self::assertSame($kept, $this->names());
    }

    public function testTheErasureStopsAtItsLimit(): void
    {
        foreach (['export-aaaaaa', 'export-bbbbbb', 'export-cccccc'] as $name) {
            touch($this->directory.'/'.$name, time() - 100);
        }

        $store = new LocalExportFileStore($this->directory);

        self::assertSame([], $store->eraseWrittenBefore(new DateTimeImmutable(), 0));
        self::assertCount(3, $this->names());
        self::assertSame([], $store->eraseWrittenBefore(new DateTimeImmutable(), 2));
        self::assertCount(1, $this->names());
        self::assertSame([], $store->eraseWrittenBefore(new DateTimeImmutable(), 1));
        self::assertSame([], $this->names());
    }

    public function testAnUnreadableDirectoryIsRefused(): void
    {
        $this->expectException(ExportRefused::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('the directory "%s/missing" cannot be read.', $this->directory));

        new LocalExportFileStore($this->directory.'/missing')->eraseWrittenBefore(new DateTimeImmutable(), 10);
    }

    public function testALeftoverThatCannotBeErasedIsRefused(): void
    {
        touch($this->directory.'/'.self::ID.'.csv', time() - 100);
        chmod($this->directory, 0o500);
        set_error_handler(static fn (): bool => true);

        try {
            new LocalExportFileStore($this->directory)->eraseWrittenBefore(new DateTimeImmutable(), 10);
            self::fail('The erasure succeeded.');
        } catch (ExportRefused $exportRefused) {
            self::assertStringContainsString('the file could not be erased.', $exportRefused->getMessage());
        } finally {
            restore_error_handler();
        }

        self::assertFileExists($this->directory.'/'.self::ID.'.csv');
    }

    public function testOnlyAnExportIsNamed(): void
    {
        $store = new LocalExportFileStore($this->directory);

        foreach ([static fn (): mixed => $store->open('../secret'), static fn () => $store->delete('x'), static fn () => $store->write('X'.substr(self::ID, 1), static function (): void {})] as $call) {
            try {
                $call();
                self::fail('A name that is not an export was taken.');
            } catch (InvalidDeliverable $invalidDeliverable) {
                self::assertSame('An export is identified by a lower-case UUID, or 32 lower-case hexadecimal digits.', $invalidDeliverable->getMessage());
            }
        }
    }

    /**
     * @return list<string> the names in the directory, sorted
     */
    private function names(): array
    {
        $paths = glob($this->directory.'/*');
        self::assertIsArray($paths);

        return array_map(basename(...), $paths);
    }
}
