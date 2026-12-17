<?php

declare(strict_types=1);

namespace Phil\PagedMediaBundle\Tests\Unit;

use Override;
use Phil\PagedMediaBundle\Application\Exception\StorageFailed;
use Phil\PagedMediaBundle\Application\Output;
use Phil\PagedMediaBundle\Infrastructure\Storage\DirectoryStorage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

#[CoversClass(DirectoryStorage::class)]
#[CoversClass(StorageFailed::class)]
final class DirectoryStorageTest extends TestCase
{
    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-paged-media-bundle-'.bin2hex(random_bytes(6));
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testAFileIsKeptUnderItsPathInsideTheDirectory(): void
    {
        $storage = new DirectoryStorage($this->directory.'/');

        $storage->store('tickets/2026/a12.pdf', new Output('%PDF-a', 'a12.pdf'));
        $storage->store('tickets\\2026\\b3.pdf', new Output('%PDF-b', 'b3.pdf'));
        $storage->store('top.pdf', new Output('%PDF-t', 'top.pdf'));
        $storage->store('tickets/2026/a12.pdf', new Output('%PDF-c', 'a12.pdf'));

        self::assertSame('%PDF-c', file_get_contents($this->directory.'/tickets/2026/a12.pdf'));
        self::assertSame('%PDF-b', file_get_contents($this->directory.'/tickets/2026/b3.pdf'));
        self::assertSame('%PDF-t', file_get_contents($this->directory.'/top.pdf'));
        self::assertSame(['tickets', 'top.pdf'], $this->files($this->directory));
        self::assertSame(['a12.pdf', 'b3.pdf'], $this->files($this->directory.'/tickets/2026'));
    }

    public function testTheDirectoriesAndFilesItCreatesArePrivateWhateverTheUmask(): void
    {
        mkdir($this->directory, 0o700);
        mkdir($this->directory.'/shared', 0o755);
        chmod($this->directory.'/shared', 0o755);
        $umask = umask(0);

        try {
            new DirectoryStorage($this->directory)->store('shared/a.pdf', new Output('%PDF-a', 'a.pdf'));
            new DirectoryStorage($this->directory)->store('tickets/2026/b.pdf', new Output('', 'b.pdf'));
        } finally {
            umask($umask);
        }

        self::assertSame(0o755, fileperms($this->directory.'/shared') & 0o777, 'A directory under the storage keeps its mode.');
        self::assertSame(0o600, fileperms($this->directory.'/shared/a.pdf') & 0o777);
        self::assertSame(0o700, fileperms($this->directory.'/tickets') & 0o777);
        self::assertSame(0o700, fileperms($this->directory.'/tickets/2026') & 0o777);
        self::assertSame(0o600, fileperms($this->directory.'/tickets/2026/b.pdf') & 0o777);
        self::assertSame('', file_get_contents($this->directory.'/tickets/2026/b.pdf'));
    }

    public function testNothingIsWrittenOutsideADirectoryThatCannotBeWritten(): void
    {
        mkdir($this->directory, 0o500);

        if (is_writable($this->directory)) {
            self::markTestSkipped('This user writes in a read-only directory, as root does.');
        }

        $before = $this->strayFiles();

        try {
            new DirectoryStorage($this->directory)->store('a.pdf', new Output('%PDF', 'a.pdf'));
            self::fail('A file was kept in a directory that cannot be written.');
        } catch (StorageFailed $storageFailed) {
            self::assertSame(\sprintf('The file "%s/a.pdf" cannot be written.', $this->directory), $storageFailed->getMessage());
        } finally {
            chmod($this->directory, 0o700);
        }

        self::assertSame([], $this->files($this->directory));
        self::assertSame($before, $this->strayFiles());
    }

    public function testTheStorageDirectoryItCreatesIsPrivateWhateverTheUmask(): void
    {
        $umask = umask(0);

        try {
            new DirectoryStorage($this->directory.'/storage')->store('a.pdf', new Output('%PDF', 'a.pdf'));
        } finally {
            umask($umask);
        }

        self::assertSame(0o700, fileperms($this->directory) & 0o777);
        self::assertSame(0o700, fileperms($this->directory.'/storage') & 0o777);
        self::assertSame(0o600, fileperms($this->directory.'/storage/a.pdf') & 0o777);
    }

    #[DataProvider('openModes')]
    public function testAStorageDirectoryOpenToOtherUsersIsRefusedNeverNarrowed(int $mode): void
    {
        mkdir($this->directory);
        chmod($this->directory, $mode);

        try {
            new DirectoryStorage($this->directory)->store('tickets/a.pdf', new Output('%PDF', 'a.pdf'));
            self::fail('A file was kept in a storage directory open to other users.');
        } catch (StorageFailed $storageFailed) {
            self::assertSame(\sprintf('The storage directory "%s" is open to other users (mode %04o): narrow it to its owner, with mode 0700, or set storage.served_by_web_server.', $this->directory, $mode), $storageFailed->getMessage());
        }

        clearstatcache();
        self::assertSame($mode, fileperms($this->directory) & 0o777);
        self::assertSame([], $this->files($this->directory));
    }

    /**
     * @return iterable<array{int}>
     */
    public static function openModes(): iterable
    {
        yield 'readable by the group' => [0o740];
        yield 'searchable by the group' => [0o710];
        yield 'writable by the group' => [0o720];
        yield 'readable by others' => [0o704];
        yield 'searchable by others' => [0o701];
        yield 'writable by others' => [0o702];
        yield 'open to all' => [0o777];
    }

    public function testAStorageDirectoryServedByAWebServerMayBeOpen(): void
    {
        mkdir($this->directory);
        chmod($this->directory, 0o755);

        new DirectoryStorage($this->directory, servedByWebServer: true)->store('tickets/a.pdf', new Output('%PDF', 'a.pdf'));

        clearstatcache();
        self::assertSame(0o755, fileperms($this->directory) & 0o777);
        self::assertSame(0o700, fileperms($this->directory.'/tickets') & 0o777);
        self::assertSame(0o600, fileperms($this->directory.'/tickets/a.pdf') & 0o777);
    }

    #[DataProvider('outsidePaths')]
    public function testAPathThatLeavesTheDirectoryIsRefused(string $path): void
    {
        $this->expectException(StorageFailed::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('A rendered file is kept under a relative path inside the storage; "%s" is not one.', $path));

        new DirectoryStorage($this->directory)->store($path, new Output('%PDF', 'a.pdf'));
    }

    /**
     * @return iterable<array{string}>
     */
    public static function outsidePaths(): iterable
    {
        yield [''];
        yield [' '];
        yield ['/etc/passwd'];
        yield ['\\server\\share.pdf'];
        yield ['../a.pdf'];
        yield ['tickets/../../a.pdf'];
        yield ['tickets\\..\\a.pdf'];
        yield ["a\0.pdf"];
    }

    public function testADirectoryThatCannotBeMadeIsReported(): void
    {
        mkdir($this->directory, 0o700);
        file_put_contents($this->directory.'/tickets', 'a file, not a directory');

        $this->expectException(StorageFailed::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The directory "%s/tickets" cannot be made.', $this->directory));

        new DirectoryStorage($this->directory)->store('tickets/a.pdf', new Output('%PDF', 'a.pdf'));
    }

    public function testAFileThatCannotBeWrittenIsReported(): void
    {
        mkdir($this->directory, 0o700);
        mkdir($this->directory.'/a.pdf');

        $this->expectException(StorageFailed::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The file "%s/a.pdf" cannot be written.', $this->directory));

        try {
            new DirectoryStorage($this->directory)->store('a.pdf', new Output('%PDF', 'a.pdf'));
        } finally {
            self::assertSame(['a.pdf'], $this->files($this->directory));
        }
    }

    /**
     * @return list<string>
     */
    private function files(string $directory): array
    {
        $files = scandir($directory);
        self::assertIsArray($files);
        $files = array_values(array_diff($files, ['.', '..']));
        sort($files);

        return $files;
    }

    /**
     * The files tempnam() would leave in the system's temporary directory after falling back on it.
     *
     * @return list<string>
     */
    private function strayFiles(): array
    {
        $files = glob(sys_get_temp_dir().'/.pdf-*');

        return false === $files ? [] : $files;
    }
}
