<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Infrastructure;

use Doctrine\ORM\EntityManager;
use Phil\MediaBundle\Application\ImageFormat;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Domain\Media\Orientation;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Domain\Model\MediaCollection;
use Phil\MediaBundle\Domain\ValueObject\FileInfo;
use Phil\MediaBundle\Infrastructure\Console\OrientationCommand;
use Phil\MediaBundle\Infrastructure\Doctrine\DoctrineMediaRepository;
use Phil\MediaBundle\Infrastructure\Image\GdImageProcessor;
use Phil\MediaBundle\Infrastructure\Storage\FilesystemStorage;
use Phil\MediaBundle\Tests\Unit\Fixtures\Database;
use Phil\MediaBundle\Tests\Unit\Fixtures\Images;
use Phil\MediaBundle\Tests\Unit\Fixtures\Oriented;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(OrientationCommand::class)]
#[CoversClass(MediaLibrary::class)]
#[CoversClass(Media::class)]
final class OrientationCommandTest extends TestCase
{
    private const string PREVIEW = 'data:image/webp;base64,UklGRg==';

    private EntityManager $entityManager;

    private DoctrineMediaRepository $repository;

    private FilesystemStorage $storage;

    private MediaLibrary $library;

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->entityManager = Database::entityManager();
        $this->repository = new DoctrineMediaRepository($this->entityManager);
        $this->storage = new FilesystemStorage(Images::directory());
        $this->clock = new MockClock('2026-12-24 12:00 UTC');
        $this->library = new MediaLibrary($this->repository, $this->storage, new GdImageProcessor(), $this->clock, placeholder: ImageFormat::of('placeholder', 16, 16, 'fit', 40));
    }

    public function testThePhotosKeptOnTheirSideAreCorrectedOnce(): void
    {
        $events = MediaCollection::create('events', 'Events');
        $this->repository->save($events);
        $side = $this->keptBefore(Oriented::jpeg(Orientation::Clockwise), 48, 96, [0.25, 0.1]);
        $centred = $this->keptBefore(Oriented::jpeg(Orientation::HalfTurn), 96, 48, [0.5, 0.5]);
        $grouped = $this->keptBefore(Oriented::jpeg(Orientation::HalfTurn), 96, 48, [0.25, 0.1], $events);
        $upright = $this->keptBefore(Oriented::jpeg(Orientation::Upright), 96, 48, [0.25, 0.1]);
        $unknown = $this->keptBefore(Oriented::jpeg(Orientation::Clockwise), null, null, [0.25, 0.1]);
        $lost = $this->keptBefore(Oriented::jpeg(Orientation::Clockwise), 48, 96, [0.5, 0.5]);
        $this->storage->deletePrefix('originals/'.$lost->id);

        $dry = $this->execute(['--dry-run' => true]);
        self::assertStringContainsString(' 3 photo(s) to turn, 1 missing file(s).', $dry->getDisplay());
        self::assertSame([48, 96, [0.25, 0.1], 'stale', self::PREVIEW], $this->state($side));

        $run = $this->execute([]);
        self::assertSame(Command::SUCCESS, $run->getStatusCode());
        self::assertStringContainsString(' 3 photo(s) turned, 1 missing file(s).', $run->getDisplay());
        self::assertStringContainsString('Focal points to look at', $run->getDisplay());
        self::assertStringContainsString($grouped->id.' (photo.jpg)', $run->getDisplay());
        self::assertStringNotContainsString($side->id, $run->getDisplay());
        self::assertStringNotContainsString($centred->id, $run->getDisplay());

        [$width, $height, $focalPoint, $rendered, $preview] = $this->state($side);
        self::assertSame([96, 48, null], [$width, $height, $rendered]);
        self::assertEqualsWithDelta([0.9, 0.25], $focalPoint, 1e-9);
        self::assertNotSame(self::PREVIEW, $preview);
        self::assertStringStartsWith('data:image/webp;base64,', (string) $preview);
        self::assertSame([96, 48, [0.25, 0.1], null], \array_slice($this->state($grouped), 0, 4));
        self::assertSame([96, 48, [0.25, 0.1], 'stale', self::PREVIEW], $this->state($upright));
        self::assertSame([null, null, [0.25, 0.1], 'stale', self::PREVIEW], $this->state($unknown));

        $corrected = $this->state($side);
        $this->execute([]);
        self::assertSame($corrected, $this->state($side), 'run again, nothing is turned twice');
    }

    public function testTheFocalPointOfASquarePhotoIsToBeLookedAt(): void
    {
        $square = Oriented::withChunk(Images::png(20, 20), Oriented::exif(6));
        $moved = $this->keptBefore($square, 20, 20, [0.25, 0.1]);

        self::assertStringContainsString($moved->id, $this->execute([])->getDisplay());
        self::assertSame([20, 20, [0.25, 0.1]], \array_slice($this->state($moved), 0, 3));
    }

    public function testAPhotoIsCorrectedWithoutPreviews(): void
    {
        $this->library = new MediaLibrary($this->repository, $this->storage, new GdImageProcessor(), $this->clock);
        $side = $this->keptBefore(Oriented::jpeg(Orientation::Clockwise), 48, 96, [0.5, 0.5]);
        $this->execute([]);

        self::assertSame([96, 48, [0.5, 0.5], null, null], $this->state($side));
    }

    public function testAnUprightLibraryHasNothingToLookAt(): void
    {
        $this->keptBefore(Images::png(20, 10), 20, 10, [0.25, 0.1]);
        $display = $this->execute([])->getDisplay();

        self::assertStringContainsString(' 0 photo(s) turned, 0 missing file(s).', $display);
        self::assertStringNotContainsString('Focal points', $display);
        self::assertSame('phil:media:orientation', new OrientationCommand($this->repository, $this->library)->getName());
        self::assertSame(100, OrientationCommand::PAGE);
    }

    /**
     * A medium as 0.7.1 recorded it, with a rendering and a preview.
     *
     * @param array{float, float} $focalPoint
     */
    private function keptBefore(string $contents, ?int $width, ?int $height, array $focalPoint, ?MediaCollection $collection = null): Media
    {
        $this->clock->modify('+1 second');
        $media = Media::upload(FileInfo::of('photo.jpg', 'image/jpeg', \strlen($contents), $width, $height), $collection, $this->clock->now());
        $media->focus(...$focalPoint);
        $media->preview(self::PREVIEW);

        $this->storage->write($media->storageKey(), $contents);
        $this->storage->write("formats/{$media->id}/1/thumb-25-10.webp", 'stale');

        $this->repository->save($media);

        return $media;
    }

    /**
     * @return array{?int, ?int, array{float, float}, ?string, ?string}
     */
    private function state(Media $media): array
    {
        $this->entityManager->clear();
        $kept = $this->repository->get($media->id);
        self::assertInstanceOf(Media::class, $kept);

        return [$kept->file()->width, $kept->file()->height, $kept->focalPoint(), $this->storage->read("formats/{$media->id}/1/thumb-25-10.webp"), $kept->placeholder()];
    }

    /**
     * @param array<string, mixed> $input
     */
    private function execute(array $input): CommandTester
    {
        $tester = new CommandTester(new OrientationCommand($this->repository, $this->library, 2));
        $tester->execute($input);

        return $tester;
    }
}
