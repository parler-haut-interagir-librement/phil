<?php

declare(strict_types=1);

namespace Phil\AudioBundle\Tests\Unit;

use InvalidArgumentException;
use Override;
use Phil\Audio\AudioFormat;
use Phil\Audio\Peaks;
use Phil\AudioBundle\Application\Exception\AudioNotFound;
use Phil\AudioBundle\Infrastructure\MediaBundle\MediaLibraryAudioFiles;
use Phil\AudioBundle\Infrastructure\MediaBundle\MediaRenditions;
use Phil\AudioBundle\Infrastructure\MediaBundle\MediaStorageRenditions;
use Phil\AudioBundle\Tests\Support\FailingTemporaryFile;
use Phil\AudioBundle\Tests\Support\MemoryMedia;
use Phil\MediaBundle\Application\Contract\StreamingMediaStorage;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Exception\MediaStorageFailed;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;
use Throwable;

#[CoversClass(MediaLibraryAudioFiles::class)]
#[CoversClass(MediaStorageRenditions::class)]
#[CoversClass(MediaRenditions::class)]
final class MediaBundleTest extends TestCase
{
    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-audio-media-'.sodium_bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    #[Override]
    protected function tearDown(): void
    {
        $files = glob($this->directory.'/*/*');
        array_map(unlink(...), false === $files ? [] : $files);
        $files = glob($this->directory.'/*');
        array_map(static fn (string $file): bool => is_dir($file) ? rmdir($file) : unlink($file), false === $files ? [] : $files);
        rmdir($this->directory);
    }

    public function testAnUploadedFileIsCopiedForAJobAndDeletedOnRelease(): void
    {
        $media = new MemoryMedia();
        $upload = $this->directory.'/episode one.mp3';
        file_put_contents($upload, 'ID3 audio');
        $medium = $media->library()->upload($upload, 'episode one.mp3');
        unlink($upload);
        $files = new MediaLibraryAudioFiles($media, $media->library(), $this->directory.'/');
        $copy = $files->localCopy($medium->id);

        self::assertMatchesRegularExpression('#^'.preg_quote($this->directory, '#').'/phil-audio-source-[0-9a-f]{16}/source$#', $copy);
        self::assertSame('ID3 audio', file_get_contents($copy));

        $files->release($copy);
        self::assertFileDoesNotExist($copy);
        self::assertDirectoryDoesNotExist(\dirname($copy));
    }

    public function testTheCopyIsBornInADirectoryOfItsOwnOpenToItsOwnerOnlyWhateverTheUmask(): void
    {
        $media = new MemoryMedia();
        $upload = $this->directory.'/u.mp3';
        file_put_contents($upload, 'u');
        $medium = $media->library()->upload($upload, 'u.mp3');
        $files = new MediaLibraryAudioFiles($media, $media->library(), $this->directory);
        $umask = umask(0);

        try {
            $copy = $files->localCopy($medium->id);
        } finally {
            umask($umask);
        }

        self::assertNotSame($this->directory, \dirname($copy));
        self::assertSame(0o700, fileperms(\dirname($copy)) & 0o777);
        self::assertSame(0o600, fileperms($copy) & 0o777);
        $files->release($copy);
        self::assertSame([], glob($this->directory.'/phil-audio-source-*'));
    }

    public function testALongRecordingIsStreamedIntoTheCopy(): void
    {
        $media = new MemoryMedia();
        $upload = $this->directory.'/long.flac';
        $contents = random_bytes(3_000_000);
        file_put_contents($upload, $contents);
        $medium = $media->library()->upload($upload, 'long.flac');
        unlink($upload);
        $files = new MediaLibraryAudioFiles($media, $media->library(), $this->directory);

        $copy = $files->localCopy($medium->id);

        self::assertSame(hash('xxh128', $contents), hash_file('xxh128', $copy));
        self::assertSame(0o600, fileperms($copy) & 0o777);
        $files->release($copy);
        self::assertFileDoesNotExist($copy);
    }

    public function testTheStreamOfTheOriginalIsClosedOnceCopied(): void
    {
        $media = new MemoryMedia();
        $storage = new class($media) implements StreamingMediaStorage {
            /** @var list<resource> */
            public array $opened = [];

            public function __construct(
                private readonly MemoryMedia $media,
            ) {
            }

            /**
             * @return resource
             */
            public function readStream(string $key): mixed
            {
                $stream = fopen('php://memory', 'w+');

                if (false === $stream) {
                    throw new RuntimeException('No stream in memory.');
                }

                fwrite($stream, (string) $this->media->read($key));
                rewind($stream);
                $this->opened[] = $stream;

                return $stream;
            }

            public function write(string $key, string $contents): void
            {
                $this->media->write($key, $contents);
            }

            public function read(string $key): ?string
            {
                return $this->media->read($key);
            }

            public function deletePrefix(string $prefix): void
            {
                $this->media->deletePrefix($prefix);
            }
        };
        $library = new MediaLibrary($media, $storage, $media, new MockClock('2026-12-16 10:00:00'));
        $upload = $this->directory.'/a.mp3';
        file_put_contents($upload, 'ID3 audio');
        $medium = $library->upload($upload, 'a.mp3');
        $files = new MediaLibraryAudioFiles($media, $library, $this->directory.'/');

        $copy = $files->localCopy($medium->id);

        self::assertSame('ID3 audio', file_get_contents($copy));
        self::assertCount(1, $storage->opened);
        self::assertFalse(\is_resource($storage->opened[0]), 'the stream of the original is closed');
        $files->release($copy);
    }

    public function testACopyIsReadableByItsOwnerOnly(): void
    {
        $media = new MemoryMedia();
        $upload = $this->directory.'/b.mp3';
        file_put_contents($upload, str_repeat('b', 70_000));
        $medium = $media->library()->upload($upload, 'b.mp3');
        $files = new MediaLibraryAudioFiles($media, $media->library(), $this->directory);
        $copy = $files->localCopy($medium->id);

        self::assertSame(0o600, fileperms($copy) & 0o777);
        self::assertSame(70_000, filesize($copy));
        $files->release($copy);
    }

    public function testAMissingOriginalIsAFileGoneAndLeavesNoCopy(): void
    {
        $media = new MemoryMedia();
        $upload = $this->directory.'/c.mp3';
        file_put_contents($upload, 'c');
        $medium = $media->library()->upload($upload, 'c.mp3');
        unlink($upload);
        $media->files = [];
        $files = new MediaLibraryAudioFiles($media, $media->library(), $this->directory);

        try {
            $files->localCopy($medium->id);
            self::fail('A missing original is refused.');
        } catch (AudioNotFound $audioNotFound) {
            self::assertInstanceOf(InvalidMedia::class, $audioNotFound->getPrevious());
            self::assertSame($audioNotFound->getPrevious()->getMessage(), $audioNotFound->getMessage());
        }

        self::assertSame([], glob($this->directory.'/phil-audio-source-*'));
    }

    /**
     * The failure goes through as it is, never as a recording that is missing: the job is tried again.
     */
    public function testAFailingStorageLeavesNoCopy(): void
    {
        foreach ([new RuntimeException('The storage is down.'), MediaStorageFailed::on('The storage is down.')] as $failure) {
            $media = new MemoryMedia();
            $upload = $this->directory.'/d.mp3';
            file_put_contents($upload, 'd');
            $medium = $media->library()->upload($upload, 'd.mp3');
            unlink($upload);
            $media->readFailure = $failure;
            $files = new MediaLibraryAudioFiles($media, $media->library(), $this->directory);

            try {
                $files->localCopy($medium->id);
                self::fail('A failing storage fails the copy.');
            } catch (Throwable $thrown) {
                self::assertSame($failure, $thrown);
            }

            self::assertSame([], glob($this->directory.'/phil-audio-source-*'));
        }
    }

    public function testADirectoryThatCannotHoldTheCopyIsReported(): void
    {
        $media = new MemoryMedia();
        $upload = $this->directory.'/e.mp3';
        file_put_contents($upload, 'e');
        $medium = $media->library()->upload($upload, 'e.mp3');
        $files = new MediaLibraryAudioFiles($media, $media->library(), $this->directory.'/missing');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('No temporary file can be created in "'.$this->directory.'/missing".');
        $files->localCopy($medium->id);
    }

    #[DataProvider('failingDisks')]
    public function testADiskThatFailsTheWritingOrTheFlushingFailsTheCopyAndLeavesNoCopy(string $failing): void
    {
        $media = new MemoryMedia();
        $upload = $this->directory.'/f.mp3';
        file_put_contents($upload, 'f');
        $medium = $media->library()->upload($upload, 'f.mp3');
        $files = new MediaLibraryAudioFiles($media, $media->library(), FailingTemporaryFile::directory($failing));

        try {
            $files->localCopy($medium->id);
            self::fail('A disk that fails fails the copy.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame(\sprintf('The copy of %s could not be written.', $medium->id), $runtimeException->getMessage());
        }

        self::assertCount(2, FailingTemporaryFile::$deleted);
        self::assertMatchesRegularExpression('#^'.FailingTemporaryFile::PROTOCOL.'://disk/phil-audio-source-[0-9a-f]{16}/source$#', FailingTemporaryFile::$deleted[0]);
        self::assertSame(\dirname(FailingTemporaryFile::$deleted[0]), FailingTemporaryFile::$deleted[1]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function failingDisks(): iterable
    {
        yield 'the writing fails' => ['write'];
        yield 'the flushing fails' => ['flush'];
    }

    public function testADirectoryWhoseCopyCannotBeOpenedIsDeleted(): void
    {
        $media = new MemoryMedia();
        $upload = $this->directory.'/g.mp3';
        file_put_contents($upload, 'g');
        $medium = $media->library()->upload($upload, 'g.mp3');
        $files = new MediaLibraryAudioFiles($media, $media->library(), FailingTemporaryFile::directory('open'));

        try {
            $files->localCopy($medium->id);
            self::fail('A copy that cannot be opened fails.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('No temporary file can be created in "'.FailingTemporaryFile::PROTOCOL.'://disk".', $runtimeException->getMessage());
        }

        self::assertCount(1, FailingTemporaryFile::$deleted);
        self::assertMatchesRegularExpression('#^'.FailingTemporaryFile::PROTOCOL.'://disk/phil-audio-source-[0-9a-f]{16}$#', FailingTemporaryFile::$deleted[0]);
    }

    public function testACopyInADirectoryWhoseNameHoldsPatternCharactersIsReleased(): void
    {
        $media = new MemoryMedia();
        $upload = $this->directory.'/h.mp3';
        file_put_contents($upload, 'h');
        $medium = $media->library()->upload($upload, 'h.mp3');
        mkdir($this->directory.'/a+(b)');
        $files = new MediaLibraryAudioFiles($media, $media->library(), $this->directory.'/a+(b)');
        $copy = $files->localCopy($medium->id);

        $files->release($copy);

        self::assertFileDoesNotExist($copy);
        self::assertSame([], glob($this->directory.'/a+(b)/*'));
    }

    public function testOnlyItsOwnCopiesAreDeleted(): void
    {
        $media = new MemoryMedia();
        $files = new MediaLibraryAudioFiles($media, $media->library(), $this->directory);
        $other = $this->directory.'/kept';
        file_put_contents($other, 'x');

        mkdir($this->directory.'/phil-audio-source-0123456789abcdef');
        file_put_contents($this->directory.'/phil-audio-source-0123456789abcdef/kept', 'x');
        file_put_contents($this->directory.'/phil-audio-source-0123456789abcdef/source.kept', 'x');

        $files->release($other);
        $files->release($this->directory.'/phil-audio-source-missing');
        $files->release($this->directory.'/phil-audio-source-0123456789abcdef/kept');
        $files->release($this->directory.'/phil-audio-source-0123456789abcdef/source.kept');
        $files->release($this->directory.'/phil-audio-source-0123456789abcdef/../kept');
        $files->release('/elsewhere'.$this->directory.'/phil-audio-source-0123456789abcdef/source');
        self::assertFileExists($other);
        self::assertFileExists($this->directory.'/phil-audio-source-0123456789abcdef/kept');
        self::assertFileExists($this->directory.'/phil-audio-source-0123456789abcdef/source.kept');

        $this->expectException(AudioNotFound::class);
        $this->expectExceptionMessageIsOrContains('No medium has the identifier "nope".');
        $files->localCopy('nope');
    }

    public function testTheSystemTemporaryDirectoryIsTheDefault(): void
    {
        $media = new MemoryMedia();
        $upload = $this->directory.'/a.mp3';
        file_put_contents($upload, 'a');
        $medium = $media->library()->upload($upload, 'a.mp3');
        $files = new MediaLibraryAudioFiles($media, $media->library());
        $copy = $files->localCopy($medium->id);

        self::assertStringStartsWith(rtrim(sys_get_temp_dir(), '/').'/phil-audio-source-', $copy);
        $files->release($copy);
        self::assertFileDoesNotExist($copy);
    }

    public function testRenditionsAndWaveformsAreKeptUnderTheMedium(): void
    {
        $media = new MemoryMedia();
        $store = new MediaStorageRenditions($media, '/sounds/');
        $file = $this->directory.'/r.opus';
        file_put_contents($file, 'OPUS');
        $peaks = new Peaks(8_000, 800, 8, [-1, 1]);

        $store->save('m-1', 'opus_64', AudioFormat::Opus, $file);
        $store->save('m-1', 'opus_64', AudioFormat::Opus, $file, excerpt: true);
        $store->savePeaks('m-1', $peaks);

        self::assertSame(['sounds/m-1/opus_64.opus' => 'OPUS', 'sounds/m-1/opus_64-excerpt.opus' => 'OPUS', 'sounds/m-1/peaks.json' => $peaks->toJson()], $media->files);
        self::assertEquals($peaks, $store->peaks('m-1'));
        self::assertNull($store->peaks('m-2'));
        self::assertSame('audio/m/peaks.json', new MediaStorageRenditions($media)->key('m', 'peaks.json'));
    }

    public function testTheRenditionsOfAMediumAreDeletedWithIt(): void
    {
        $media = new MemoryMedia();
        $store = new MediaStorageRenditions($media);
        $library = new MediaLibrary($media, $media, $media, new MockClock('2026-12-16 10:00:00'), derivedFiles: [new MediaRenditions($store)]);
        $upload = $this->directory.'/a.mp3';
        file_put_contents($upload, 'ID3 audio');
        $medium = $library->upload($upload, 'a.mp3');
        $files = new MediaLibraryAudioFiles($media, $library, $this->directory.'/');
        $file = $this->directory.'/r.opus';
        file_put_contents($file, 'OPUS');
        $other = $medium->id.'0';

        foreach ([$medium->id, $other] as $id) {
            $store->save($id, 'opus_64', AudioFormat::Opus, $file);
            $store->save($id, 'opus_64', AudioFormat::Opus, $file, excerpt: true);
            $store->savePeaks($id, new Peaks(8_000, 800, 8, [-1, 1]));
        }

        self::assertTrue($files->exists($medium->id));
        self::assertFalse($files->exists($other));

        $library->delete($medium);

        self::assertFalse($files->exists($medium->id));
        self::assertNull($store->peaks($medium->id));
        self::assertSame(['audio/'.$other.'/opus_64.opus', 'audio/'.$other.'/opus_64-excerpt.opus', 'audio/'.$other.'/peaks.json'], array_keys($media->files), 'a medium whose identifier starts the same is kept');

        $store->delete('m-never-kept');
        self::assertCount(3, $media->files);
    }

    public function testAKeyNeverLeavesTheFolderOfItsMedium(): void
    {
        $store = new MediaStorageRenditions(new MemoryMedia());
        self::assertSame('audio/'.str_repeat('a', 64).'/x', $store->key(str_repeat('a', 64), 'x'));

        foreach (['../etc', '', 'a/b', str_repeat('a', 65), "a\n"] as $name) {
            try {
                $store->key($name, 'peaks.json');
                self::fail('The name "'.$name.'" is refused.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('holds letters, digits, "_" and "-" only, 64 at most.', $exception->getMessage());
            }
        }

        $this->expectException(InvalidArgumentException::class);
        $store->save('m', '../x', AudioFormat::Mp3, __FILE__);
    }
}
