<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Infrastructure;

use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnableToListContents;
use League\Flysystem\UnableToReadFile;
use Override;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Exception\MediaStorageFailed;
use Phil\MediaBundle\Infrastructure\Storage\FlysystemStorage;
use Phil\MediaBundle\Tests\Unit\Fixtures\Images;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FlysystemStorage::class)]
final class FlysystemStorageTest extends TestCase
{
    public function testFilesAreWrittenReadAndDeleted(): void
    {
        $filesystem = new Filesystem(new InMemoryFilesystemAdapter());
        $storage = new FlysystemStorage($filesystem);

        $storage->write('originals/a/1/photo.png', 'one');
        $storage->write('originals/a/2/photo.png', 'two');
        $storage->write('formats/a/1/thumb.webp', 'three');
        $storage->write('originals/b/1/photo.png', 'four');

        self::assertSame(['one', 'two', null], [$storage->read('originals/a/1/photo.png'), $storage->read('originals/a/2/photo.png'), $storage->read('originals/a/3/photo.png')]);

        $stream = $storage->readStream('originals/a/2/photo.png');
        self::assertNotNull($stream);
        self::assertSame('two', stream_get_contents($stream));
        fclose($stream);
        self::assertNull($storage->readStream('originals/a/3/photo.png'));

        $storage->deletePrefix('originals/a/');
        self::assertSame([null, null, 'three', 'four'], [$storage->read('originals/a/1/photo.png'), $storage->read('originals/a/2/photo.png'), $storage->read('formats/a/1/thumb.webp'), $storage->read('originals/b/1/photo.png')]);
        $storage->deletePrefix('formats/a/1/thumb.webp');
        self::assertNull($storage->read('formats/a/1/thumb.webp'));
        $storage->deletePrefix('originals/b');
        self::assertFalse($filesystem->fileExists('originals/b/1/photo.png'));
        $storage->deletePrefix('nothing/');
    }

    public function testTheFilesOfAFolderAreNamed(): void
    {
        $storage = new FlysystemStorage(new Filesystem(new InMemoryFilesystemAdapter()));
        $storage->write('formats/a/1/original-public', 'one');
        $storage->write('formats/a/1/thumb.webp', 'two');
        $storage->write('formats/a/1/nested/deeper.webp', 'three');

        $names = $storage->fileNames('formats/a/1/');
        sort($names);

        self::assertSame(['original-public', 'thumb.webp'], $names);
        self::assertSame([], $storage->fileNames('formats/none'));

        try {
            $storage->fileNames('../outside');
            self::fail('A folder outside was listed.');
        } catch (InvalidMedia $invalidMedia) {
            self::assertSame('"../outside" is not a storage key.', $invalidMedia->getMessage());
        }

        $unlisted = new FlysystemStorage(new Filesystem(new class extends InMemoryFilesystemAdapter {
            #[Override]
            public function listContents(string $path, bool $deep): never
            {
                throw new UnableToListContents('refused');
            }
        }));

        try {
            $unlisted->fileNames('formats/a/');
            self::fail('A refused folder was listed.');
        } catch (InvalidMedia $invalidMedia) {
            self::assertInstanceOf(MediaStorageFailed::class, $invalidMedia);
            self::assertStringStartsWith('The storage failed on "formats/a": ', $invalidMedia->getMessage());
        }
    }

    public function testADirectoryOnTheServer(): void
    {
        $directory = Images::directory();
        $storage = new FlysystemStorage(new Filesystem(new LocalFilesystemAdapter($directory)));

        $storage->write('formats/a/1/thumb.webp', 'kept');
        self::assertSame('kept', file_get_contents($directory.'/formats/a/1/thumb.webp'));
        $storage->deletePrefix('formats/a/');
        self::assertDirectoryDoesNotExist($directory.'/formats/a');
        self::assertDirectoryExists($directory.'/formats');
    }

    public function testAKeyStaysInsideAndAFailureIsInvalidMedia(): void
    {
        $storage = new FlysystemStorage(new Filesystem(new InMemoryFilesystemAdapter()));

        foreach (['', '/etc/passwd', '../outside', 'a/../../outside'] as $key) {
            foreach ([static fn (): ?string => $storage->read($key), static fn () => $storage->write($key, 'x'), static fn () => $storage->deletePrefix($key), static fn (): mixed => $storage->readStream($key)] as $operation) {
                try {
                    $operation();
                    self::fail($key);
                } catch (InvalidMedia $invalidMedia) {
                    self::assertNotInstanceOf(MediaStorageFailed::class, $invalidMedia);
                    self::assertSame(\sprintf('"%s" is not a storage key.', $key), $invalidMedia->getMessage());
                }
            }
        }

        self::assertNull($storage->read('a..b'));

        $file = Images::file('x');
        $broken = new FlysystemStorage(new Filesystem(new LocalFilesystemAdapter(\dirname($file))));

        try {
            $broken->write(basename($file).'/inside', 'x');
            self::fail('A file was written under a file.');
        } catch (InvalidMedia $invalidMedia) {
            self::assertInstanceOf(MediaStorageFailed::class, $invalidMedia);
            self::assertStringStartsWith(\sprintf('The storage failed on "%s/inside": ', basename($file)), $invalidMedia->getMessage());
            self::assertNotNull($invalidMedia->getPrevious());
        }

        $unreadable = new FlysystemStorage(new Filesystem(new class extends InMemoryFilesystemAdapter {
            #[Override]
            public function readStream(string $path): never
            {
                throw UnableToReadFile::fromLocation($path, 'refused');
            }
        }));
        $unreadable->write('a', 'x');

        try {
            $unreadable->readStream('a');
            self::fail('A refused stream was read.');
        } catch (InvalidMedia $invalidMedia) {
            self::assertInstanceOf(MediaStorageFailed::class, $invalidMedia);
            self::assertStringStartsWith('The storage failed on "a": ', $invalidMedia->getMessage());
        }
    }
}
