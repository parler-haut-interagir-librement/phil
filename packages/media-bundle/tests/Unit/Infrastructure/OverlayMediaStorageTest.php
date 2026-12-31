<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use FilesystemIterator;
use LogicException;
use Override;
use Phil\MediaBundle\Application\ImageFormat;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Application\MediaPurge;
use Phil\MediaBundle\Application\MediaStorage;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Infrastructure\Doctrine\DoctrineDerivedFilesDeletionRepository;
use Phil\MediaBundle\Infrastructure\Doctrine\DoctrineMediaRepository;
use Phil\MediaBundle\Infrastructure\Image\GdImageProcessor;
use Phil\MediaBundle\Infrastructure\Storage\FilesystemStorage;
use Phil\MediaBundle\Infrastructure\Storage\OverlayMediaStorage;
use Phil\MediaBundle\Tests\Unit\Fixtures\Database;
use Phil\MediaBundle\Tests\Unit\Fixtures\Images;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Clock\MockClock;

/**
 * A test site on a copy of the public database, which reads the public originals and changes none of the public files.
 */
#[CoversClass(OverlayMediaStorage::class)]
final class OverlayMediaStorageTest extends TestCase
{
    private string $public;

    private DoctrineMediaRepository $repository;

    private MockClock $clock;

    private Media $media;

    protected function setUp(): void
    {
        $this->public = Images::directory();
        $this->repository = new DoctrineMediaRepository(Database::entityManager());
        $this->clock = new MockClock(new DateTimeImmutable('2026-11-04 12:00 UTC'));
        $public = $this->library(new FilesystemStorage($this->public));
        $this->media = $public->upload(Images::file(Images::png(400, 200)), 'a.png');
        $public->rendered($this->media, 'thumb', 'png');
    }

    public function testThePublicOriginalIsReadAndItsRenderingsAreNot(): void
    {
        $shared = new FilesystemStorage($this->public);
        $overlay = $this->overlay();
        $rendering = $this->files()[0];
        self::assertStringStartsWith('formats/', $rendering);

        self::assertSame(Images::png(400, 200), $overlay->read($this->media->storageKey()));
        $stream = $overlay->readStream($this->media->storageKey());
        self::assertIsResource($stream);
        self::assertSame(Images::png(400, 200), stream_get_contents($stream));
        self::assertNotNull($shared->read($rendering));
        self::assertNull($overlay->read($rendering));
        self::assertNull($overlay->readStream($rendering));
        self::assertNull($overlay->read('originals/none'));
        self::assertNull($overlay->readStream('originals/none'));
        self::assertSame([], $overlay->fileNames(\dirname($rendering)));
    }

    public function testNothingDoneOnTheTestSiteChangesThePublicFiles(): void
    {
        $before = $this->contents();
        $overlay = $this->overlay();
        $library = $this->library($overlay);

        $library->rendered($this->media, 'thumb', 'png');
        $library->focus($this->media, 0.1, 0.2);
        $library->replace($this->media, Images::file(Images::png(40, 20)), 'b.png');
        self::assertSame(Images::png(40, 20), $library->original($this->media));
        new MediaPurge($this->repository, $overlay, new DoctrineDerivedFilesDeletionRepository(Database::entityManager()), $this->clock)->purge();
        $library->delete($this->media);

        self::assertSame($before, $this->contents());
    }

    public function testEachSiteShowsItsOwnFileOfTheSameVersion(): void
    {
        $key = 'originals/x/2/photo.png';
        $shared = new FilesystemStorage($this->public);
        $overlay = $this->overlay();
        $shared->write($key, 'public');
        $overlay->write($key, 'test');

        self::assertSame(['public', 'test'], [$shared->read($key), $overlay->read($key)]);
        $stream = $overlay->readStream($key);
        self::assertIsResource($stream);
        self::assertSame('test', stream_get_contents($stream));
        self::assertSame(['photo.png'], $overlay->fileNames('originals/x/2'));
    }

    public function testAStorageThatNamesNoFilesIsRefused(): void
    {
        $silent = new class implements MediaStorage {
            #[Override]
            public function write(string $key, string $contents): void
            {
                throw new LogicException('Nothing is written.');
            }

            #[Override]
            public function read(string $key): ?string
            {
                return null;
            }

            #[Override]
            public function deletePrefix(string $prefix): void
            {
                throw new LogicException('Nothing is deleted.');
            }
        };

        $this->expectException(InvalidMedia::class);
        $this->expectExceptionMessageIsOrContains('The storage names no files.');
        new OverlayMediaStorage($silent, new FilesystemStorage($this->public))->fileNames('formats');
    }

    private function overlay(): OverlayMediaStorage
    {
        return new OverlayMediaStorage(new FilesystemStorage(Images::directory()), new FilesystemStorage($this->public));
    }

    private function library(MediaStorage $storage): MediaLibrary
    {
        return new MediaLibrary($this->repository, $storage, new GdImageProcessor(), $this->clock, ['thumb' => ImageFormat::of('thumb', 100, 100)]);
    }

    /**
     * @return list<string> the keys of the public files, in order
     */
    private function files(): array
    {
        return array_keys($this->contents());
    }

    /**
     * @return array<string, string> the public files, by key
     */
    private function contents(): array
    {
        $contents = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->public, FilesystemIterator::SKIP_DOTS)) as $file) {
            $contents[substr($file->getPathname(), \strlen($this->public) + 1)] = (string) file_get_contents($file->getPathname());
        }

        ksort($contents);

        return $contents;
    }
}
