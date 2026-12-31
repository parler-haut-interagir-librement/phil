<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Tests\Unit\Infrastructure;

use LogicException;
use Override;
use Phil\MediaBundle\Application\ImageFormat;
use Phil\MediaBundle\Application\ImageProcessor;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Domain\Exception\MediaStorageFailed;
use Phil\MediaBundle\Infrastructure\Storage\FilesystemStorage;
use Phil\PressKitBundle\Application\KitFile;
use Phil\PressKitBundle\Application\KitMedium;
use Phil\PressKitBundle\Infrastructure\Media\MediaLibraryKitFiles;
use Phil\PressKitBundle\Tests\Unit\Fixture\MemoryMediaRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;

#[CoversClass(MediaLibraryKitFiles::class)]
final class MediaLibraryKitFilesTest extends TestCase
{
    private string $directory;

    private MemoryMediaRepository $media;

    private MediaLibrary $library;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-press-kit-media-'.bin2hex(random_bytes(4));
        $this->media = new MemoryMediaRepository();
        $images = new class implements ImageProcessor {
            #[Override]
            public function render(string $image, ImageFormat $format, array $focalPoint, string $type): string
            {
                throw new LogicException('No image is rendered.');
            }
        };
        $this->library = new MediaLibrary($this->media, new FilesystemStorage($this->directory.'/storage'), $images, new MockClock());
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testTheFileOfAMediumIsItsCurrentVersion(): void
    {
        $media = $this->library->upload($this->source('Fact sheet'), 'facts.txt');

        $file = new MediaLibraryKitFiles($this->media, $this->library)->file($media->id);

        self::assertEquals(new KitFile('facts.txt', 'text/plain', 'Fact sheet'), $file);
    }

    public function testAMediumIsDescribedWithoutItsFile(): void
    {
        $media = $this->library->upload($this->source('Fact sheet'), 'facts.txt');
        $media->describe(null, credit: 'Photo: X');
        $media->license('CC-BY-4.0');
        new Filesystem()->remove($this->directory.'/storage');

        self::assertEquals(new KitMedium(10, 'Photo: X', 'CC-BY-4.0'), new MediaLibraryKitFiles($this->media, $this->library)->describe($media->id));
    }

    public function testAMediumGoneIsNone(): void
    {
        self::assertNull(new MediaLibraryKitFiles($this->media, $this->library)->describe('0193a5b2-7c1d-7e8f-9a0b-1c2d3e4f5a6b'));
        self::assertNull(new MediaLibraryKitFiles($this->media, $this->library)->file('0193a5b2-7c1d-7e8f-9a0b-1c2d3e4f5a6b'));
    }

    public function testAMediumWhoseFileIsMissingIsNone(): void
    {
        $media = $this->library->upload($this->source('Fact sheet'), 'facts.txt');
        new Filesystem()->remove($this->directory.'/storage');

        self::assertNull(new MediaLibraryKitFiles($this->media, $this->library)->file($media->id));
    }

    public function testAStorageThatFailsIsNotAMissingFile(): void
    {
        $media = $this->library->upload($this->source('Fact sheet'), 'facts.txt');
        $path = $this->directory.'/storage/'.$media->storageKey();
        chmod($path, 0);

        if (is_readable($path)) {
            self::markTestSkipped('Root reads every file.');
        }

        $this->expectException(MediaStorageFailed::class);
        new MediaLibraryKitFiles($this->media, $this->library)->file($media->id);
    }

    private function source(string $contents): string
    {
        $path = $this->directory.'/source-'.bin2hex(random_bytes(4));
        new Filesystem()->dumpFile($path, $contents);

        return $path;
    }
}
