<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Doctrine\ORM\EntityManager;
use Phil\MediaBundle\Application\Contract\DerivedFiles;
use Phil\MediaBundle\Application\DeleteBehaviour;
use Phil\MediaBundle\Application\ImageFormat;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Application\MediaReference;
use Phil\MediaBundle\Application\MediaReferences;
use Phil\MediaBundle\Application\NoMediaReferences;
use Phil\MediaBundle\Application\Xmp\ImageOrientation;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Exception\MediaInUse;
use Phil\MediaBundle\Domain\Media\AiDisclosure;
use Phil\MediaBundle\Domain\Media\DeclaredField;
use Phil\MediaBundle\Domain\Media\Orientation;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Domain\Model\MediaCollection;
use Phil\MediaBundle\Domain\Model\MediaVersion;
use Phil\MediaBundle\Domain\ValueObject\MediaId;
use Phil\MediaBundle\Infrastructure\Doctrine\DoctrineMediaRepository;
use Phil\MediaBundle\Infrastructure\Image\GdImageProcessor;
use Phil\MediaBundle\Infrastructure\Storage\FilesystemStorage;
use Phil\MediaBundle\Tests\Unit\Fixtures\Database;
use Phil\MediaBundle\Tests\Unit\Fixtures\Growing;
use Phil\MediaBundle\Tests\Unit\Fixtures\Images;
use Phil\MediaBundle\Tests\Unit\Fixtures\Oriented;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;

#[CoversClass(MediaLibrary::class)]
#[CoversClass(DoctrineMediaRepository::class)]
#[CoversClass(NoMediaReferences::class)]
final class MediaLibraryTest extends TestCase
{
    private EntityManager $entityManager;

    private DoctrineMediaRepository $repository;

    private FilesystemStorage $storage;

    private string $directory;

    private MediaLibrary $library;

    protected function setUp(): void
    {
        $this->entityManager = Database::entityManager();
        $this->repository = new DoctrineMediaRepository($this->entityManager);
        $this->directory = Images::directory();
        $this->storage = new FilesystemStorage($this->directory);
        $clock = new readonly class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-11-04 12:00 UTC');
            }
        };
        $this->library = new MediaLibrary($this->repository, $this->storage, new GdImageProcessor(), $clock, ['thumb' => ImageFormat::of('thumb', 100, 100)]);
    }

    public function testAnOriginalIsServedStrippedWithoutSourceTypes(): void
    {
        $media = $this->library->upload(Images::file(Images::png(40, 20)), 'a.png');

        self::assertSame(Images::png(40, 20), $this->library->publicOriginal($media));
        self::assertFileExists($this->directory.'/formats/'.$media->id.'/1/original-stripped');
    }

    public function testWhatAnEarlierVersionCachedForThePublicIsDeletedNeverServed(): void
    {
        $media = $this->library->upload(Images::file(Images::png(40, 20)), 'a.png');
        $earlier = $this->directory.'/formats/'.$media->id.'/1/original-public';
        mkdir(\dirname($earlier), 0o777, true);
        file_put_contents($earlier, 'LEAKED');

        self::assertSame(Images::png(40, 20), $this->library->publicOriginal($media));
        self::assertFileDoesNotExist($earlier);
    }

    public function testAnImageIsUploadedRenderedReplacedAndDeleted(): void
    {
        $collection = MediaCollection::create('events', 'Événements');
        $this->repository->save($collection);
        $media = $this->library->upload(Images::file(Images::png(400, 200)), 'fête.png', $collection);
        $this->entityManager->clear();
        $stored = $this->repository->get($media->id);

        self::assertNotNull($stored);
        self::assertSame(['fête.png', 'image/png', 400, 200, '2026-11-04T12:00:00+00:00', 'events'], [$stored->file()->filename, $stored->file()->mimeType, $stored->file()->width, $stored->file()->height, $stored->updatedAt()->format('c'), $stored->collection()?->key]);
        self::assertSame(Images::png(400, 200), $this->library->original($stored));
        self::assertSame([$media->id], array_map(static fn (Media $one): string => $one->id, $this->repository->inCollection($this->repository->collection('events'))));
        self::assertSame([], $this->repository->inCollection(null));
        self::assertNull($this->repository->collection('none'));

        $thumb = $this->library->rendered($stored, 'thumb', 'webp');
        self::assertSame('WEBP', substr($thumb, 8, 4));
        self::assertFileExists($this->directory.'/formats/'.$media->id.'/1/thumb-50-50-'.$this->library->format('thumb')->fingerprint().'.webp');
        file_put_contents($this->directory.'/formats/'.$media->id.'/1/thumb-50-50-'.$this->library->format('thumb')->fingerprint().'.webp', 'kept');
        self::assertSame('kept', $this->library->rendered($stored, 'thumb', 'webp'));
        $stored->focus(0.0, 0.25);
        self::assertSame("\x89PNG", substr($this->library->rendered($stored, 'thumb', 'png'), 0, 4));
        self::assertFileExists($this->directory.'/formats/'.$media->id.'/1/thumb-0-25-'.$this->library->format('thumb')->fingerprint().'.png');

        self::assertSame([], $this->library->replace($stored, Images::file(Images::png(40, 20)), 'fête-2.png'));
        self::assertDirectoryDoesNotExist($this->directory.'/formats/'.$media->id.'/1');
        $this->entityManager->clear();
        $replaced = $this->repository->get($media->id);
        self::assertNotNull($replaced);
        self::assertSame([2, 40, Images::png(40, 20)], [$replaced->version(), $replaced->file()->width, $this->library->original($replaced)]);
        self::assertSame([1], array_map(static fn (MediaVersion $version): int => $version->number, $this->repository->versions($replaced)));

        $replaced->describe('La fête', 'Des lanternes', 'Ada');
        $replaced->license('CC-BY-4.0', AiDisclosure::Assisted);
        self::assertSame(DeclaredField::cases(), $this->library->replace($replaced, Images::file(Images::png(40, 20)), 'fête-3.png'));
        self::assertSame(['La fête', 'Des lanternes', 'Ada', 'CC-BY-4.0', AiDisclosure::Assisted], [$replaced->title(), $replaced->alt(), $replaced->credit(), $replaced->licenseId(), $replaced->aiDisclosure()]);

        $this->library->delete($replaced);
        $this->entityManager->clear();
        self::assertNull($this->repository->get($media->id));
        self::assertDirectoryDoesNotExist($this->directory.'/originals/'.$media->id);
        self::assertDirectoryDoesNotExist($this->directory.'/formats/'.$media->id);
        self::assertSame(['thumb'], $this->library->formats());
    }

    public function testAFileOverTheBoundIsRefusedAndTheOneAtTheBoundIsKept(): void
    {
        $library = $this->bounded(20);
        $media = $library->upload(Images::file(str_repeat('a', 20)), 'a.txt');
        self::assertSame(str_repeat('a', 20), $library->original($media));

        foreach ([
            static fn (): Media => $library->upload(Images::file(str_repeat('a', 21)), 'b.txt'),
            static function () use ($library, $media): void {
                $library->replace($media, Images::file(str_repeat('a', 21)), 'b.txt');
            },
        ] as $write) {
            try {
                $write();
                self::fail('The file is a byte too large.');
            } catch (InvalidMedia $invalidMedia) {
                self::assertSame('The file "b.txt" is larger than 20 bytes, the most a medium holds.', $invalidMedia->getMessage());
            }
        }

        self::assertSame(str_repeat('a', 20), $library->original($media));
        self::assertSame(21, $this->library->upload(Images::file(str_repeat('a', 21)), 'b.txt')->file()->size, 'Without a bound, any file is taken in.');
    }

    public function testAFileOverTheBoundIsRefusedBeforeItIsRead(): void
    {
        $library = $this->bounded(16_777_216);
        $file = Images::file('a');
        $stream = fopen($file, 'r+');
        self::assertIsResource($stream);
        ftruncate($stream, 16_777_217);
        fclose($stream);
        memory_reset_peak_usage();
        $before = memory_get_peak_usage();

        try {
            $library->upload($file, 'b.txt');
            self::fail('The file is a byte too large.');
        } catch (InvalidMedia) {
            self::assertLessThan(8_388_608, memory_get_peak_usage() - $before);
        }
    }

    #[RunInSeparateProcess]
    public function testAFileThatGrewSinceItsSizeWasReadIsRefused(): void
    {
        Growing::$size = 20;
        $library = $this->bounded(20);
        self::assertSame(str_repeat('a', 20), $library->original($library->upload(Images::file(str_repeat('a', 20)), 'a.txt')));

        $this->expectException(InvalidMedia::class);
        $this->expectExceptionMessageIsOrContains('The file "b.txt" is larger than 20 bytes, the most a medium holds.');
        $library->upload(Images::file(str_repeat('a', 21)), 'b.txt');
    }

    /**
     * @param int<0, max> $bytes
     */
    private function bounded(int $bytes): MediaLibrary
    {
        return new MediaLibrary($this->repository, $this->storage, new GdImageProcessor(), new NativeClock(), maxBytes: $bytes);
    }

    public function testADocumentIsKeptButNotRendered(): void
    {
        $media = $this->library->upload(Images::file('%PDF-1.4 a document'), 'rapport.pdf');

        self::assertSame(['application/pdf', null, null], [$media->file()->mimeType, $media->file()->width, $media->file()->height]);
        self::assertSame('%PDF-1.4 a document', $this->library->original($media));

        $locked = Images::file(Images::png(4, 4));
        chmod($locked, 0o000);

        foreach ([
            [fn (): string => $this->library->rendered($media, 'thumb', 'webp'), $media->id.' is not an image.'],
            [fn (): string => $this->library->rendered($media, 'poster', 'webp'), 'There is no format "poster".'],
            [fn (): string => $this->library->rendered($media, 'thumb', 'gif'), 'An image is rendered as webp, avif, jpeg, png; not as "gif".'],
            [fn (): Media => $this->library->upload($this->directory.'/missing.png', 'missing.png'), 'The file "missing.png" cannot be read.'],
            [fn (): Media => $this->library->upload($this->directory, 'originals'), 'The file "originals" cannot be read.'],
            [fn (): Media => $this->library->upload($locked, 'locked.png'), 'The file "locked.png" cannot be read.'],
        ] as [$call, $message]) {
            try {
                $call();
                self::fail($message);
            } catch (InvalidMedia $invalidMedia) {
                self::assertSame($message, $invalidMedia->getMessage());
            }
        }

        $this->storage->deletePrefix('originals/'.$media->id.'/');
        $this->expectException(InvalidMedia::class);
        $this->expectExceptionMessageIsOrContains('The file of '.$media->id.' is missing.');

        $this->library->original($media);
    }

    public function testEachMediumKeepsItsOwnFiles(): void
    {
        $first = $this->library->upload(Images::file(Images::png(40, 20)), 'a.png');
        $second = $this->library->upload(Images::file(Images::png(40, 20)), 'b.png');
        $this->library->rendered($second, 'thumb', 'png');

        $this->library->delete($first);

        self::assertSame(Images::png(40, 20), $this->library->original($second));
        self::assertFileExists($this->directory.'/formats/'.$second->id.'/1/thumb-50-50-'.$this->library->format('thumb')->fingerprint().'.png');
        self::assertDirectoryExists($this->directory.'/originals');
        self::assertDirectoryExists($this->directory.'/formats');
    }

    public function testWhatOtherPackagesDeriveFromAMediumIsDeletedWithItAfterItsRecord(): void
    {
        $repository = $this->repository;
        $derived = new class($repository) implements DerivedFiles {
            /** @var list<array{string, bool}> the medium, and whether its record was still there */
            public array $deleted = [];

            public function __construct(
                private readonly DoctrineMediaRepository $repository,
            ) {
            }

            public function deleteFor(string $mediaId): void
            {
                $this->deleted[] = [$mediaId, $this->repository->get($mediaId) instanceof Media];
            }
        };
        $restrict = new class implements MediaReferences {
            public function of(MediaId $id): array
            {
                return [new MediaReference(MediaCollection::class, 'cover', 1, DeleteBehaviour::Restrict)];
            }

            public function detach(MediaId $id, MediaReference $reference): void
            {
            }
        };
        $library = new MediaLibrary($this->repository, $this->storage, new GdImageProcessor(), new NativeClock(), derivedFiles: [$derived, $derived]);
        $media = $library->upload(Images::file('x'), 'a.mp3');

        $library->delete($media);

        self::assertSame([[$media->id, false], [$media->id, false]], $derived->deleted);
        self::assertNull($this->repository->get($media->id));

        $used = new MediaLibrary($this->repository, $this->storage, new GdImageProcessor(), new NativeClock(), references: $restrict, derivedFiles: [$derived]);
        $kept = $used->upload(Images::file('y'), 'b.mp3');

        try {
            $used->delete($kept);
            self::fail('A medium in use is deleted.');
        } catch (MediaInUse) {
        }

        self::assertCount(2, $derived->deleted, 'nothing is deleted for a medium kept');
    }

    public function testNarrowerWidthsAndTheOriginalAreRenderedOnDemand(): void
    {
        $library = new MediaLibrary($this->repository, $this->storage, new GdImageProcessor(), new NativeClock(), ['wide' => ImageFormat::of('wide', 300, 100, widths: [150, 600])], ImageFormat::original(70, [100]));
        $media = $library->upload(Images::file(Images::png(400, 200)), 'a.png');

        self::assertSame([150, 50], \array_slice((array) getimagesizefromstring($library->rendered($media, 'wide', 'png', 150)), 0, 2));
        self::assertFileExists($this->directory.'/formats/'.$media->id.'/1/wide-50-50-'.$library->format('wide')->atWidth(150)->fingerprint().'@150.png');
        self::assertSame([300, 100], \array_slice((array) getimagesizefromstring($library->rendered($media, 'wide', 'png', 600)), 0, 2));
        self::assertSame([400, 200], \array_slice((array) getimagesizefromstring($library->rendered($media, 'original', 'png')), 0, 2));
        self::assertSame('WEBP', substr($library->rendered($media, 'original', 'webp'), 8, 4));
        self::assertFileExists($this->directory.'/formats/'.$media->id.'/1/original-50-50-'.$library->format('original')->fingerprint().'.webp');
        self::assertSame([100, 50], \array_slice((array) getimagesizefromstring($library->rendered($media, 'original', 'png', 100)), 0, 2));
        self::assertSame(['original', 70], [$library->format('original')->name, $library->format('original')->quality]);
        self::assertSame([80, []], [$this->library->format('original')->quality, $this->library->format('original')->widths]);
        self::assertSame('wide', $library->format('wide')->name);

        foreach ([[static fn (): string => $library->rendered($media, 'wide', 'png', 200), 'The format "wide" is not rendered 200 pixels wide.'], [static fn (): ImageFormat => $library->format('none'), 'There is no format "none".']] as [$call, $message]) {
            try {
                $call();
                self::fail($message);
            } catch (InvalidMedia $invalidMedia) {
                self::assertSame($message, $invalidMedia->getMessage());
            }
        }
    }

    public function testTheFocalPointNamesTheRenderedFile(): void
    {
        $media = $this->library->upload(Images::file(Images::png(40, 20)), 'a.png');
        $media->focus(0.125, 0.874);

        $this->library->rendered($media, 'thumb', 'png');
        $media->focus(0.874, 0.125);
        $this->library->rendered($media, 'thumb', 'png');

        self::assertFileExists($this->directory.'/formats/'.$media->id.'/1/thumb-13-87-'.$this->library->format('thumb')->fingerprint().'.png');
        self::assertFileExists($this->directory.'/formats/'.$media->id.'/1/thumb-87-13-'.$this->library->format('thumb')->fingerprint().'.png');
    }

    public function testMovingTheFocalPointDeletesTheRenderingsAroundTheOldOne(): void
    {
        $media = $this->library->upload(Images::file(Images::png(40, 20)), 'a.png');
        $this->library->rendered($media, 'thumb', 'png');
        $kept = $this->directory.'/formats/'.$media->id.'/1/thumb-50-50-'.$this->library->format('thumb')->fingerprint().'.png';

        $this->library->focus($media, 0.501, 0.499);
        self::assertFileExists($kept);

        $this->library->focus($media, 0.2, 0.3);
        self::assertFileDoesNotExist($kept);
        $this->entityManager->clear();
        self::assertSame([0.2, 0.3], $this->repository->get($media->id)?->focalPoint());

        $stored = $this->repository->get($media->id);
        self::assertNotNull($stored);
        $this->library->rendered($stored, 'thumb', 'png');
        self::assertFileExists($this->directory.'/formats/'.$media->id.'/1/thumb-20-30-'.$this->library->format('thumb')->fingerprint().'.png');

        $this->library->focus($stored, 0.204, 0.296);
        $this->entityManager->clear();
        self::assertSame([0.204, 0.296], $this->repository->get($media->id)?->focalPoint());
        self::assertFileExists($this->directory.'/formats/'.$media->id.'/1/thumb-20-30-'.$this->library->format('thumb')->fingerprint().'.png');
    }

    public function testACollectionIsListedNewestFirstAPageAtATime(): void
    {
        $collection = MediaCollection::create('events', 'Événements');
        $this->repository->save($collection);
        $ids = [];

        foreach (['2026-11-01', '2026-11-03', '2026-11-02'] as $day) {
            $library = new MediaLibrary($this->repository, $this->storage, new GdImageProcessor(), new readonly class($day) implements ClockInterface {
                public function __construct(
                    private string $day,
                ) {
                }

                public function now(): DateTimeImmutable
                {
                    return new DateTimeImmutable($this->day.' UTC');
                }
            });
            $ids[$day] = $library->upload(Images::file('x'), $day.'.txt', $collection)->id;
        }

        $sameDay = new MediaLibrary($this->repository, $this->storage, new GdImageProcessor(), new readonly class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-11-02 UTC');
            }
        })->upload(Images::file('x'), 'same.txt', $collection)->id;
        $tie = [$sameDay, $ids['2026-11-02']];
        rsort($tie);

        self::assertSame([$ids['2026-11-03'], ...$tie, $ids['2026-11-01']], $this->ids($this->repository->inCollection($collection)));
        self::assertSame([$tie[1], $ids['2026-11-01']], $this->ids($this->repository->inCollection($collection, 2, 2)));
        self::assertSame([$ids['2026-11-03']], $this->ids($this->repository->inCollection($collection, 1)));
        self::assertCount(4, $this->repository->inCollection($collection, 51));

        for ($i = 0; $i < 47; ++$i) {
            $this->library->upload(Images::file('x'), $i.'.txt', $collection);
        }

        self::assertCount(50, $this->repository->inCollection($collection));
        self::assertCount(1, $this->repository->inCollection($collection, offset: 50));

        $this->repository->save(MediaCollection::create('books', 'Livres'), MediaCollection::create('azure', 'Livres'), MediaCollection::create('art', 'Arts'), MediaCollection::create('zoo', 'Animaux'));
        self::assertSame(['zoo', 'art', 'azure', 'books', 'events'], array_map(static fn (MediaCollection $collection): string => $collection->key, $this->repository->collections()));
    }

    public function testVersionsAreListedNewestFirst(): void
    {
        $other = $this->library->upload(Images::file('other'), 'b.txt');
        $this->library->replace($other, Images::file('again'), 'b.txt');
        $media = $this->library->upload(Images::file('one'), 'a.txt');
        $this->library->replace($media, Images::file('two'), 'a.txt');
        $this->library->replace($media, Images::file('three'), 'a.txt');

        self::assertSame([2, 1], array_map(static fn (MediaVersion $version): int => $version->number, $this->repository->versions($media)));
    }

    public function testWithoutAClockItIsNow(): void
    {
        $media = new MediaLibrary($this->repository, $this->storage, new GdImageProcessor(), new NativeClock())->upload(Images::file('x'), 'a.txt');

        self::assertEqualsWithDelta(time(), $media->updatedAt()->getTimestamp(), 5);
        self::assertSame(['image/webp', 'image/avif', 'image/jpeg', 'image/png'], array_values(MediaLibrary::TYPES));
    }

    public function testAPhotoIsRecordedAsItIsSeen(): void
    {
        foreach (Orientation::cases() as $orientation) {
            foreach (['jpg' => Oriented::jpeg($orientation), 'avif' => Oriented::avif($orientation)] as $extension => $photo) {
                $file = $this->library->upload(Images::file($photo), 'photo.'.$extension)->file();
                self::assertSame([96, 48], [$file->width, $file->height], $orientation->name);
            }
        }

        $heic = $this->library->upload(Images::file(Oriented::heic()), 'photo.heic')->file();
        self::assertSame(['image/heic', 96, 48], [$heic->mimeType, $heic->width, $heic->height]);
    }

    public function testThePublicOriginalKeepsItsOrientationAlone(): void
    {
        foreach (Orientation::cases() as $orientation) {
            $served = $this->library->publicOriginal($this->library->upload(Images::file(Oriented::jpeg($orientation)), 'photo.jpg'));

            self::assertSame($orientation, ImageOrientation::read($served));
            self::assertStringNotContainsString('hil', $served);
        }
    }

    public function testAPublicOriginalConvertedWholeIsUprightAlready(): void
    {
        // Without its end, the stripper refuses the file and GD still reads it.
        $media = $this->library->upload(Images::file(substr(Oriented::jpeg(Orientation::Clockwise), 0, -2)), 'photo.jpg');
        $served = $this->library->publicOriginal($media);

        self::assertSame(Orientation::Upright, ImageOrientation::read($served));
        self::assertSame([96, 48, Oriented::QUARTERS], Oriented::seen($served));
    }

    /**
     * @param list<Media> $media
     *
     * @return list<string>
     */
    private function ids(array $media): array
    {
        return array_map(static fn (Media $one): string => $one->id, $media);
    }
}
