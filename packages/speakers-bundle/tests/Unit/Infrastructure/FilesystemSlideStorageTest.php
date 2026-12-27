<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Infrastructure;

use InvalidArgumentException;
use Override;
use Phil\SpeakersBundle\Infrastructure\Storage\FilesystemSlideStorage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;

#[CoversClass(FilesystemSlideStorage::class)]
final class FilesystemSlideStorageTest extends TestCase
{
    private const string FOLDER = '01a2b4cf-6509-7679-b00b-e212c51c3dd4';

    private const string KEY = self::FOLDER.'/01a2b4cf-6509-7679-b00b-e212c51c3dd5.pdf';

    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-speakers-storage/'.bin2hex(random_bytes(8));
        new Filesystem()->dumpFile($this->directory.'/upload', 'Maps');
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testAFileIsKeptForTheServerAlone(): void
    {
        $before = umask(0);
        $storage = new FilesystemSlideStorage($this->directory.'/kept//');
        $storage->write(self::KEY, $this->directory.'/upload');
        umask($before);
        $stream = $storage->read(self::KEY);

        self::assertIsResource($stream);
        self::assertSame('Maps', stream_get_contents($stream));
        self::assertSame([$this->directory.'/kept/'.self::KEY], glob($this->directory.'/kept/*/*'));
        self::assertSame([0o640, 0o750], [fileperms($this->directory.'/kept/'.self::KEY) & 0o777, fileperms($this->directory.'/kept/'.self::FOLDER) & 0o777]);

        new Filesystem()->dumpFile($this->directory.'/upload', 'Atlas');
        $storage->write(self::KEY, $this->directory.'/upload');
        self::assertStringEqualsFile($this->directory.'/kept/'.self::KEY, 'Atlas');

        $storage->delete(self::KEY);
        $storage->delete(self::KEY);
        self::assertNull($storage->read(self::KEY));
    }

    /**
     * The file kept stays whole until the new one is there, written beside it.
     */
    public function testAFailureLeavesTheFileKept(): void
    {
        $storage = new FilesystemSlideStorage($this->directory);
        $storage->write(self::KEY, $this->directory.'/upload');
        new Filesystem()->mkdir($this->directory.'/'.self::KEY.'.part');

        foreach (['missing', 'upload'] as $file) {
            try {
                $storage->write(self::KEY, $this->directory.'/'.$file);
                self::fail('The file was replaced.');
            } catch (RuntimeException $runtimeException) {
                self::assertSame('The file of the slides cannot be written.', $runtimeException->getMessage());
                self::assertStringEqualsFile($this->directory.'/'.self::KEY, 'Maps');
            }
        }
    }

    public function testAFileThatCannotBeWritten(): void
    {
        $storage = new FilesystemSlideStorage($this->directory);

        try {
            $storage->write(self::KEY, $this->directory.'/missing');
            self::fail('A file that is not there was kept.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The file of the slides cannot be written.', $runtimeException->getMessage());
        }

        // The place of the file is taken: what was copied beside does not stay.
        new Filesystem()->mkdir($this->directory.'/'.self::KEY.'/x');

        try {
            $storage->write(self::KEY, $this->directory.'/upload');
            self::fail('A directory was replaced.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The file of the slides cannot be written.', $runtimeException->getMessage());
            self::assertSame([$this->directory.'/'.self::KEY], glob($this->directory.'/'.self::FOLDER.'/*'));
        }

        self::assertNull($storage->read(self::KEY));
        $storage->delete(self::KEY);
        $this->expectExceptionObject(new RuntimeException('The directory of the slides cannot be created.'));
        new FilesystemSlideStorage($this->directory.'/upload')->write(self::KEY, $this->directory.'/upload');
    }

    #[TestWith(['../'.self::KEY])]
    #[TestWith([self::KEY."\n"])]
    #[TestWith([self::FOLDER.'/../../passwd.pdf'])]
    #[TestWith([self::KEY.'.php'])]
    #[TestWith([self::KEY.'xyz'])]
    #[TestWith([''])]
    public function testAKeyThatIsNotOneOfTheBundle(string $key): void
    {
        $this->expectException(InvalidArgumentException::class);
        new FilesystemSlideStorage($this->directory)->read($key);
    }
}
