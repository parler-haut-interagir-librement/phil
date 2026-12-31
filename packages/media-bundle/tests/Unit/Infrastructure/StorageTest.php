<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Infrastructure;

use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Exception\MediaStorageFailed;
use Phil\MediaBundle\Infrastructure\Storage\FilesystemStorage;
use Phil\MediaBundle\Tests\Unit\Fixtures\Images;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Exception\IOException;

#[CoversClass(FilesystemStorage::class)]
final class StorageTest extends TestCase
{
    public function testFilesAreWrittenReadAndDeleted(): void
    {
        $directory = Images::directory();
        $storage = new FilesystemStorage($directory.'/');

        $storage->write('originals/a/1/photo.png', 'one');
        $storage->write('originals/a/2/photo.png', 'two');
        $storage->write('formats/a/1/thumb.webp', 'three');
        $storage->write('originals/b/1/photo.png', 'four');

        self::assertSame(['one', 'two', null], [$storage->read('originals/a/1/photo.png'), $storage->read('originals/a/2/photo.png'), $storage->read('originals/a/3/photo.png')]);
        self::assertFileExists($directory.'/originals/a/1/photo.png');

        $storage->deletePrefix('originals/a/');
        self::assertSame([null, null, 'three', 'four'], [$storage->read('originals/a/1/photo.png'), $storage->read('originals/a/2/photo.png'), $storage->read('formats/a/1/thumb.webp'), $storage->read('originals/b/1/photo.png')]);
        self::assertDirectoryDoesNotExist($directory.'/originals/a');
        $storage->deletePrefix('formats/a/1/thumb.webp');
        self::assertNull($storage->read('formats/a/1/thumb.webp'));
        $storage->deletePrefix('nothing/');
        self::assertDirectoryExists($directory.'/originals/b');
    }

    public function testTheFilesOfAFolderAreNamed(): void
    {
        $directory = Images::directory();
        $outside = Images::directory();
        file_put_contents($outside.'/kept.png', 'kept');
        $storage = new FilesystemStorage($directory);
        $storage->write('formats/a/1/original-public', 'one');
        $storage->write('formats/a/1/thumb.webp', 'two');
        $storage->write('formats/a/1/nested/deeper.webp', 'three');
        symlink($outside.'/kept.png', $directory.'/formats/a/1/link.png');
        symlink($outside, $directory.'/formats/b');

        $names = $storage->fileNames('formats/a/1');
        sort($names);

        self::assertSame(['original-public', 'thumb.webp'], $names);
        self::assertSame($names, (static function () use ($storage): array {
            $names = $storage->fileNames('formats/a/1/');
            sort($names);

            return $names;
        })());
        self::assertSame([], $storage->fileNames('formats/b'));
        self::assertSame([], $storage->fileNames('formats/none'));
        self::assertSame([], $storage->fileNames('formats/a/1/thumb.webp'));

        chmod($directory.'/formats/a/1', 0o000);

        try {
            $storage->fileNames('formats/a/1');
            self::fail('An unreadable folder was listed.');
        } catch (InvalidMedia $invalidMedia) {
            self::assertSame('"formats/a/1" cannot be listed.', $invalidMedia->getMessage());
        } finally {
            chmod($directory.'/formats/a/1', 0o700);
        }

        $this->expectException(InvalidMedia::class);
        $storage->fileNames('../outside');
    }

    public function testAFileIsReadAsAStream(): void
    {
        $storage = new FilesystemStorage(Images::directory());
        $storage->write('originals/a/1/photo.png', 'one');

        $stream = $storage->readStream('originals/a/1/photo.png');
        self::assertNotNull($stream);
        self::assertSame(['r', 'one'], [stream_get_meta_data($stream)['mode'], stream_get_contents($stream)]);
        fclose($stream);
        self::assertNull($storage->readStream('originals/a/2/photo.png'));
        self::assertNull($storage->readStream('originals/a/1'));

        $this->expectException(InvalidMedia::class);
        $this->expectExceptionMessageIsOrContains('"../outside" is not a storage key.');
        $storage->readStream('../outside');
    }

    public function testAFilePresentButUnreadableIsAFailure(): void
    {
        $directory = Images::directory();
        $storage = new FilesystemStorage($directory);
        $storage->write('originals/a.txt', 'abc');
        chmod($directory.'/originals/a.txt', 0);

        if (is_readable($directory.'/originals/a.txt')) {
            self::markTestSkipped('Root reads every file.');
        }

        try {
            foreach ([$storage->read(...), $storage->readStream(...)] as $read) {
                try {
                    $read('originals/a.txt');
                    self::fail('An unreadable file is not a missing one.');
                } catch (MediaStorageFailed $mediaStorageFailed) {
                    self::assertSame('"originals/a.txt" cannot be read.', $mediaStorageFailed->getMessage());
                }
            }
        } finally {
            chmod($directory.'/originals/a.txt', 0o600);
        }
    }

    public function testAKeyStaysInTheDirectory(): void
    {
        $storage = new FilesystemStorage(Images::directory());

        foreach (['', '/etc/passwd', '../outside', 'a/../../outside'] as $key) {
            try {
                $storage->read($key);
                self::fail($key);
            } catch (InvalidMedia $invalidMedia) {
                self::assertSame(\sprintf('"%s" is not a storage key.', $key), $invalidMedia->getMessage());
            }
        }

        self::assertNull($storage->read('a..b'));
    }

    public function testADirectoryThatCannotBeCreatedIsAnError(): void
    {
        $file = Images::file('x');
        $storage = new FilesystemStorage($file);

        try {
            $storage->write('a/b', 'x');
            self::fail('The directory was created.');
        } catch (InvalidMedia $invalidMedia) {
            self::assertSame('The directory of "a/b" cannot be created.', $invalidMedia->getMessage());
            self::assertInstanceOf(IOException::class, $invalidMedia->getPrevious());
        }
    }

    public function testAFileIsReplacedWholeWithoutATemporaryFileLeftBehind(): void
    {
        $directory = Images::directory();
        $storage = new FilesystemStorage($directory);

        $storage->write('originals/a/1/photo.png', 'one');
        $storage->write('originals/a/1/photo.png', 'two');

        self::assertSame('two', $storage->read('originals/a/1/photo.png'));
        self::assertSame(['photo.png'], array_values(array_diff((array) scandir($directory.'/originals/a/1'), ['.', '..'])));
        self::assertSame(0o666 & ~umask(), fileperms($directory.'/originals/a/1/photo.png') & 0o777);
    }

    public function testAFileThatCannotBeWrittenIsAnError(): void
    {
        $directory = Images::directory();
        mkdir($directory.'/a/b', recursive: true);

        try {
            new FilesystemStorage($directory)->write('a/b', 'x');
            self::fail('The directory was written over.');
        } catch (InvalidMedia $invalidMedia) {
            self::assertSame('"a/b" cannot be written.', $invalidMedia->getMessage());
            self::assertInstanceOf(IOException::class, $invalidMedia->getPrevious());
        }

        self::assertSame(['b'], array_values(array_diff((array) scandir($directory.'/a'), ['.', '..'])));
    }

    public function testADeletedLinkLeavesWhatItPointsTo(): void
    {
        $directory = Images::directory();
        $outside = Images::directory();
        file_put_contents($outside.'/kept.png', 'kept');
        mkdir($directory.'/originals');
        symlink($outside, $directory.'/originals/a');
        symlink($outside.'/kept.png', $directory.'/originals/b.png');
        $storage = new FilesystemStorage($directory);

        $storage->deletePrefix('originals/a/');
        $storage->deletePrefix('originals/b.png');

        self::assertFalse(is_link($directory.'/originals/a'));
        self::assertFalse(is_link($directory.'/originals/b.png'));
        self::assertSame('kept', file_get_contents($outside.'/kept.png'));
    }

    public function testAPrefixThatCannotBeDeletedIsAnError(): void
    {
        $directory = Images::directory();
        $storage = new FilesystemStorage($directory);
        $storage->write('originals/a/1/photo.png', 'one');
        chmod($directory.'/originals/a/1', 0o500);

        try {
            $storage->deletePrefix('originals/a/');
            self::fail('The prefix was deleted.');
        } catch (InvalidMedia $invalidMedia) {
            self::assertSame('"originals/a/" cannot be deleted.', $invalidMedia->getMessage());
            self::assertInstanceOf(IOException::class, $invalidMedia->getPrevious());
        } finally {
            chmod($directory.'/originals/a/1', 0o700);
        }

        self::assertSame('one', $storage->read('originals/a/1/photo.png'));
    }
}
