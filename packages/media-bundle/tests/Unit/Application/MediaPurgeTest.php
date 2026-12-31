<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Application;

use ArrayIterator;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManager;
use LogicException;
use Phil\MediaBundle\Application\Contract\DerivedFiles;
use Phil\MediaBundle\Application\DerivedFilesOwners;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Application\MediaPurge;
use Phil\MediaBundle\Application\MediaStorage;
use Phil\MediaBundle\Application\PurgeReport;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Model\DerivedFilesDeletion;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Domain\Model\MediaCollection;
use Phil\MediaBundle\Domain\Model\MediaVersion;
use Phil\MediaBundle\Domain\Repository\MediaRepository;
use Phil\MediaBundle\Infrastructure\Doctrine\DoctrineDerivedFilesDeletionRepository;
use Phil\MediaBundle\Infrastructure\Doctrine\DoctrineMediaRepository;
use Phil\MediaBundle\Infrastructure\Image\GdImageProcessor;
use Phil\MediaBundle\Infrastructure\Storage\FilesystemStorage;
use Phil\MediaBundle\Tests\Unit\Fixtures\Database;
use Phil\MediaBundle\Tests\Unit\Fixtures\FailingDerivedFiles;
use Phil\MediaBundle\Tests\Unit\Fixtures\Images;
use Phil\MediaBundle\Tests\Unit\Fixtures\RecordingDeletions;
use Phil\MediaBundle\Tests\Unit\Fixtures\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;

#[CoversClass(MediaPurge::class)]
#[CoversClass(PurgeReport::class)]
#[CoversClass(DerivedFilesOwners::class)]
#[CoversClass(DerivedFilesDeletion::class)]
#[CoversClass(DoctrineDerivedFilesDeletionRepository::class)]
#[CoversClass(MediaLibrary::class)]
final class MediaPurgeTest extends TestCase
{
    private EntityManager $entityManager;

    private DoctrineMediaRepository $repository;

    private DoctrineDerivedFilesDeletionRepository $deletions;

    private FilesystemStorage $storage;

    private MockClock $clock;

    private RecordingLogger $logger;

    private RecordingDeletions $recorded;

    protected function setUp(): void
    {
        $this->entityManager = Database::entityManager();
        $this->repository = new DoctrineMediaRepository($this->entityManager);
        $this->deletions = new DoctrineDerivedFilesDeletionRepository($this->entityManager);
        $directory = Images::directory();
        $this->storage = new FilesystemStorage($directory);
        $this->logger = new RecordingLogger();
        $this->recorded = new RecordingDeletions($this->deletions);
        $this->clock = new MockClock(new DateTimeImmutable('2026-12-17 10:00:00', new DateTimeZone('America/Toronto')));
    }

    public function testADeletionThatFailsIsNotedAndTheMediumStaysDeleted(): void
    {
        $failing = new FailingDerivedFiles(1);
        $other = new FailingDerivedFiles();
        $library = $this->library([$failing, $other]);
        $media = $library->upload(Images::file('x'), 'a.mp3');

        $library->delete($media);

        self::assertNull($this->repository->get($media->id));
        self::assertSame([$media->id], $failing->asked);
        self::assertSame([$media->id], $other->deleted, 'the other packages are asked all the same');
        $deletion = $this->deletion($media->id);
        self::assertSame([1, 'The disk is gone.'], [$deletion->attempts(), $deletion->lastFailure()]);
        self::assertEquals(new DateTimeImmutable('2026-12-17 15:00:00 UTC'), $deletion->requestedAt());
        self::assertEquals(new DateTimeImmutable('2026-12-17 15:00:00 UTC'), $deletion->triedAt());
        self::assertSame('UTC', $deletion->triedAt()->getTimezone()->getName());
        self::assertSame([['warning', 'The files derived from the medium {media} were not all deleted; the purge tries again.']], $this->logger->logged);
        self::assertSame($media->id, $this->logger->contexts[0]['media'] ?? null);
        self::assertInstanceOf(RuntimeException::class, $this->logger->contexts[0]['exception'] ?? null);
        self::assertSame([['request', $media->id], ['failed', $media->id]], $this->recorded->calls);
    }

    public function testWithoutALoggerAFailureIsNotedAllTheSame(): void
    {
        $library = new MediaLibrary($this->repository, $this->storage, new GdImageProcessor(), $this->clock, derivedFiles: [new FailingDerivedFiles(1)], derivedDeletions: $this->deletions);
        $media = $library->upload(Images::file('x'), 'a.mp3');

        $library->delete($media);

        self::assertSame(1, $this->deletion($media->id)->attempts());

        $this->clock->modify('+2 hours');
        $failing = new FailingDerivedFiles(1);
        self::assertSame([0, 1], new MediaPurge($this->repository, $this->storage, $this->deletions, $this->clock, [$failing])->retryDerivedDeletions());
        self::assertSame(2, $this->deletion($media->id)->attempts());
    }

    public function testADeletionThatSucceedsLeavesNothingNoted(): void
    {
        $derived = new FailingDerivedFiles();
        $library = $this->library([$derived]);
        $media = $library->upload(Images::file('x'), 'a.mp3');

        $library->delete($media);

        self::assertSame([$media->id], $derived->deleted);
        self::assertNull($this->entityManager->find(DerivedFilesDeletion::class, $media->id));
        self::assertSame([], $this->logger->logged);
        self::assertSame([['request', $media->id], ['done', $media->id]], $this->recorded->calls);
    }

    public function testWithoutDerivedFilesNothingIsNoted(): void
    {
        $library = $this->library([]);
        $media = $library->upload(Images::file('x'), 'a.mp3');

        $library->delete($media);

        self::assertNull($this->repository->get($media->id));
        self::assertSame([], $this->recorded->calls);
    }

    public function testTheDeletionIsNotedBeforeTheRecordGoes(): void
    {
        $repository = $this->repository;
        $entityManager = $this->entityManager;
        $seen = [];
        $derived = new class($repository, $entityManager, $seen) implements DerivedFiles {
            /** @param list<array{bool, bool}> $seen */
            public function __construct(
                private readonly DoctrineMediaRepository $repository,
                private readonly EntityManager $entityManager,
                public array $seen,
            ) {
            }

            public function deleteFor(string $mediaId): void
            {
                $this->seen[] = [$this->repository->get($mediaId) instanceof Media, $this->entityManager->find(DerivedFilesDeletion::class, $mediaId) instanceof DerivedFilesDeletion];
            }
        };
        $library = $this->library([$derived]);
        $media = $library->upload(Images::file('x'), 'a.mp3');

        $library->delete($media);

        self::assertSame([[false, true]], $derived->seen);
    }

    public function testWithoutTheDeletionsTheFirstFailureIsThrownOnceEveryPackageWasAsked(): void
    {
        $first = new FailingDerivedFiles(1);
        $second = new FailingDerivedFiles(1, 'Second.');
        $third = new FailingDerivedFiles();
        $library = new MediaLibrary($this->repository, $this->storage, new GdImageProcessor(), $this->clock, derivedFiles: [$first, $second, $third]);
        $media = $library->upload(Images::file('x'), 'a.mp3');

        try {
            $library->delete($media);
            self::fail('The failure was swallowed.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The disk is gone.', $runtimeException->getMessage());
        }

        self::assertSame([$media->id], $third->deleted);
        self::assertNull($this->repository->get($media->id));
    }

    public function testThePurgeRetriesTheDeletionsOnceTheyAreAnHourOld(): void
    {
        $derived = new FailingDerivedFiles(2);
        $library = $this->library([$derived]);
        $media = $library->upload(Images::file('x'), 'a.mp3');
        $library->delete($media);
        $purge = $this->purge([$derived]);

        $this->clock->modify('+3599 seconds');
        $asked = new DateTimeImmutable('2026-12-17 15:00:00 UTC');
        self::assertEquals(new PurgeReport(0, 0, 0, 1, $asked), $purge->purge());
        self::assertCount(1, $derived->asked);

        $this->clock->modify('+2 seconds');
        self::assertEquals(new PurgeReport(0, 1, 0, 1, $asked), $purge->purge());
        self::assertSame([2, 'The disk is gone.'], [$this->deletion($media->id)->attempts(), $this->deletion($media->id)->lastFailure()]);
        self::assertEquals(new DateTimeImmutable('2026-12-17 16:00:01 UTC'), $this->deletion($media->id)->triedAt());
        self::assertEquals(new DateTimeImmutable('2026-12-17 15:00:00 UTC'), $this->deletion($media->id)->requestedAt());
        self::assertCount(2, $this->logger->logged);

        self::assertEquals(new PurgeReport(0, 0, 0, 1, $asked), $purge->purge(), 'tried again an hour after its last attempt');
        $this->clock->modify('+3601 seconds');
        self::assertEquals(new PurgeReport(1, 0, 0), $purge->purge());
        self::assertSame([$media->id], $derived->deleted);
        self::assertNull($this->entityManager->find(DerivedFilesDeletion::class, $media->id));
        self::assertEquals(new PurgeReport(0, 0, 0), $purge->purge());
    }

    public function testEachDeletionDueIsTriedWhateverTheOneBeforeDid(): void
    {
        $kept = $this->library([])->upload(Images::file('x'), 'a.mp3');
        $this->deletions->request($kept->id, $this->clock->now()->modify('-4 hours'));
        $this->deletions->request('00000000-0000-7000-8000-000000000001', $this->clock->now()->modify('-3 hours'));
        $this->deletions->request('00000000-0000-7000-8000-000000000002', $this->clock->now()->modify('-2 hours'));

        $derived = new FailingDerivedFiles(1);

        self::assertSame([1, 1], $this->purge([$derived])->retryDerivedDeletions());
        self::assertSame(['00000000-0000-7000-8000-000000000001', '00000000-0000-7000-8000-000000000002'], $derived->asked);
        self::assertSame(['00000000-0000-7000-8000-000000000002'], $derived->deleted);
        self::assertSame('00000000-0000-7000-8000-000000000001', $this->logger->contexts[0]['media'] ?? null);
        self::assertInstanceOf(RuntimeException::class, $this->logger->contexts[0]['exception'] ?? null);
    }

    public function testTheMediaAreReadAHundredAtATimeByDefault(): void
    {
        $repository = $this->repository;
        $pages = new class($repository) implements MediaRepository {
            /** @var list<int> */
            public array $limits = [];

            public function __construct(
                private readonly MediaRepository $media,
            ) {
            }

            public function save(Media|MediaVersion|MediaCollection ...$objects): void
            {
                $this->media->save(...$objects);
            }

            public function remove(Media|MediaCollection ...$objects): void
            {
                $this->media->remove(...$objects);
            }

            public function get(string $id): ?Media
            {
                return $this->media->get($id);
            }

            public function getMany(string ...$ids): array
            {
                return $this->media->getMany(...$ids);
            }

            public function collection(string $key): ?MediaCollection
            {
                return $this->media->collection($key);
            }

            public function collections(): array
            {
                return $this->media->collections();
            }

            public function inCollection(?MediaCollection $collection, int $limit = 50, int $offset = 0): array
            {
                $this->limits[] = $limit;

                return $this->media->inCollection($collection, $limit, $offset);
            }

            public function versions(Media $media): array
            {
                return $this->media->versions($media);
            }
        };

        self::assertSame(0, new MediaPurge($pages, $this->storage, $this->deletions, $this->clock)->eraseStaleOriginals());
        self::assertSame([100], $pages->limits);
    }

    public function testTheTableOfTheDeletions(): void
    {
        $mapping = $this->entityManager->getClassMetadata(DerivedFilesDeletion::class)->getFieldMapping('mediaId');

        self::assertSame(['media', 36, ['fixed' => true]], [$mapping->columnName, $mapping->length, $mapping->options]);
        self::assertSame('phil_media_derived_deletion', $this->entityManager->getClassMetadata(DerivedFilesDeletion::class)->getTableName());
    }

    public function testAMediumStillThereDropsItsDeletionAndKeepsItsFiles(): void
    {
        $derived = new FailingDerivedFiles();
        $media = $this->library([$derived])->upload(Images::file('x'), 'a.mp3');
        $this->deletions->request($media->id, $this->clock->now());
        $this->clock->modify('+2 hours');

        self::assertEquals(new PurgeReport(0, 0, 0), $this->purge([$derived])->purge());
        self::assertSame([], $derived->asked);
        self::assertNull($this->entityManager->find(DerivedFilesDeletion::class, $media->id));
        self::assertNotNull($this->repository->get($media->id));
    }

    public function testWhatIsLeftIsWhatFailedOrIsAnHourOld(): void
    {
        $before = $this->clock->now()->modify('-1 hour')->setTimezone(new DateTimeZone('America/Montreal'));
        self::assertSame([0, null], $this->deletions->left($before));

        $this->deletions->request('00000000-0000-7000-8000-000000000001', $before);
        $this->deletions->request('00000000-0000-7000-8000-000000000002', $this->clock->now()->modify('-10 minutes'));
        self::assertSame([0, null], $this->deletions->left($before), 'at the hour exactly, as due()');

        $this->deletions->failed('00000000-0000-7000-8000-000000000002', $this->clock->now(), 'The disk is gone.');
        self::assertEquals([1, new DateTimeImmutable('2026-12-17 14:50:00 UTC')], $this->deletions->left($before));

        $this->deletions->request('00000000-0000-7000-8000-000000000003', $before->modify('-1 second'));
        self::assertEquals([2, new DateTimeImmutable('2026-12-17 13:59:59 UTC')], $this->deletions->left($before));
    }

    public function testThePurgeRetriesWithinItsLimitTheLeastRecentlyTriedFirst(): void
    {
        $derived = new FailingDerivedFiles();
        $this->deletions->request('00000000-0000-7000-8000-000000000003', $this->clock->now()->modify('-3 hours'));
        $this->deletions->request('00000000-0000-7000-8000-000000000001', $this->clock->now()->modify('-2 hours'));
        $this->deletions->request('00000000-0000-7000-8000-000000000002', $this->clock->now()->modify('-2 hours'));

        $purge = $this->purge([$derived]);

        self::assertSame([2, 0], $purge->retryDerivedDeletions(2));
        self::assertSame(['00000000-0000-7000-8000-000000000003', '00000000-0000-7000-8000-000000000001'], $derived->deleted);
        self::assertSame([1, 0], $purge->retryDerivedDeletions(1));
        self::assertSame([0, 0], $purge->retryDerivedDeletions());

        foreach ([0, -1] as $limit) {
            try {
                $purge->retryDerivedDeletions($limit);
                self::fail((string) $limit);
            } catch (InvalidMedia $invalidMedia) {
                self::assertSame('A purge retries one deletion or more.', $invalidMedia->getMessage());
            }
        }
    }

    public function testARequestAgainStartsOver(): void
    {
        $id = '00000000-0000-7000-8000-000000000001';
        $this->deletions->request($id, new DateTimeImmutable('2026-12-01 10:00 UTC'));
        $this->deletions->failed($id, new DateTimeImmutable('2026-12-01 11:00 UTC'), str_repeat('é', 300));

        $failed = $this->deletion($id);
        self::assertSame([1, str_repeat('é', 255)], [$failed->attempts(), $failed->lastFailure()]);

        $this->deletions->request($id, new DateTimeImmutable('2026-12-02 10:00 UTC'));
        $this->entityManager->clear();
        $again = $this->deletion($id);

        self::assertSame([0, null], [$again->attempts(), $again->lastFailure()]);
        self::assertEquals([new DateTimeImmutable('2026-12-02 10:00 UTC'), new DateTimeImmutable('2026-12-02 10:00 UTC')], [$again->requestedAt(), $again->triedAt()]);
        self::assertSame([], $this->deletions->due(new DateTimeImmutable('2026-12-02 10:00 UTC'), 10));
        self::assertCount(1, $this->deletions->due(new DateTimeImmutable('2026-12-02 05:00:01 -05:00'), 10));

        $this->deletions->failed('00000000-0000-7000-8000-000000000009', new DateTimeImmutable(), 'none');
        $this->deletions->done('00000000-0000-7000-8000-000000000009');
        self::assertNull($this->entityManager->find(DerivedFilesDeletion::class, '00000000-0000-7000-8000-000000000009'));
    }

    public function testTheStalePublicOriginalsAreErasedAndNothingElse(): void
    {
        $library = $this->library([]);
        $events = MediaCollection::create('events', 'Events');
        $this->repository->save($events);
        $loose = $library->upload(Images::file(Images::png(4, 4)), 'a.png');
        $grouped = $library->upload(Images::file(Images::png(4, 4)), 'b.png', $events);
        $replaced = $library->upload(Images::file(Images::png(4, 4)), 'c.png');
        $library->replace($replaced, Images::file(Images::png(5, 5)), 'c.png');
        $hash = hash('xxh3', 'http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia');
        $stale = [
            "formats/{$loose->id}/1/original-public",
            "formats/{$loose->id}/1/original-public-{$hash}",
            "formats/{$grouped->id}/1/original-public-0123456789abcdef",
            "formats/{$replaced->id}/2/original-public",
        ];
        $kept = [
            "formats/{$loose->id}/1/original-stripped",
            "formats/{$loose->id}/1/original-stripped-{$hash}",
            "formats/{$loose->id}/1/thumb-50-50.webp",
            "formats/{$loose->id}/1/original-public-0123456789ABCDEF",
            "formats/{$loose->id}/1/original-public-0123",
            "formats/{$loose->id}/1/original-public.webp",
            "formats/{$loose->id}/1/xoriginal-public",
            "formats/{$loose->id}/1/nested/original-public",
            "formats/{$loose->id}/2/original-public",
            "formats/{$replaced->id}/1/original-public",
            'formats/00000000-0000-7000-8000-000000000001/1/original-public',
        ];

        foreach ([...$stale, ...$kept] as $key) {
            $this->storage->write($key, 'x');
        }

        self::assertEquals(new PurgeReport(0, 0, 4), $this->purge([], pageSize: 1)->purge());

        foreach ($stale as $key) {
            self::assertNull($this->storage->read($key), $key);
        }

        foreach ($kept as $key) {
            self::assertSame('x', $this->storage->read($key), $key);
        }

        self::assertSame(0, $this->purge([])->eraseStaleOriginals());
    }

    public function testAStorageThatNamesNoFilesErasesNothing(): void
    {
        $storage = $this->storage;
        $plain = new readonly class($storage) implements MediaStorage {
            public function __construct(
                private MediaStorage $storage,
            ) {
            }

            public function write(string $key, string $contents): void
            {
                $this->storage->write($key, $contents);
            }

            public function read(string $key): ?string
            {
                return $this->storage->read($key);
            }

            public function deletePrefix(string $prefix): void
            {
                throw new LogicException('Nothing is deleted.');
            }
        };
        $media = $this->library([])->upload(Images::file(Images::png(4, 4)), 'a.png');
        $this->storage->write("formats/{$media->id}/1/original-public", 'x');

        self::assertSame(0, new MediaPurge($this->repository, $plain, $this->deletions, $this->clock, [], $this->logger)->eraseStaleOriginals());
        self::assertSame([['notice', 'The storage names no files: the stale public originals stay until their medium is deleted.']], $this->logger->logged);
        self::assertSame(0, new MediaPurge($this->repository, $plain, $this->deletions, $this->clock)->eraseStaleOriginals());
    }

    public function testOwnersAreAskedTogether(): void
    {
        self::assertFalse(new DerivedFilesOwners([])->any());
        self::assertFalse(new DerivedFilesOwners(new ArrayIterator([]))->any());
        self::assertTrue(new DerivedFilesOwners([new FailingDerivedFiles()])->any());
        self::assertNull(new DerivedFilesOwners([])->deleteFor('m'));
    }

    /**
     * @param iterable<DerivedFiles> $derivedFiles
     */
    private function library(iterable $derivedFiles): MediaLibrary
    {
        return new MediaLibrary($this->repository, $this->storage, new GdImageProcessor(), $this->clock, logger: $this->logger, derivedFiles: $derivedFiles, derivedDeletions: $this->recorded);
    }

    /**
     * @param list<DerivedFiles> $derivedFiles
     * @param int<1, max>        $pageSize
     */
    private function purge(array $derivedFiles, int $pageSize = 100): MediaPurge
    {
        return new MediaPurge($this->repository, $this->storage, $this->deletions, $this->clock, $derivedFiles, $this->logger, $pageSize);
    }

    private function deletion(string $mediaId): DerivedFilesDeletion
    {
        $deletion = $this->entityManager->find(DerivedFilesDeletion::class, $mediaId);
        self::assertInstanceOf(DerivedFilesDeletion::class, $deletion);

        return $deletion;
    }

    public function testADeletionIsTriedAgainAfterAnHourWhenTheClocksGoBack(): void
    {
        $failing = new FailingDerivedFiles(1);
        $library = $this->library([$failing]);
        $media = $library->upload(Images::file('x'), 'a.mp3');
        $this->clock->modify('2026-11-01 00:25:00');
        $this->clock->sleep(3_600);

        $library->delete($media);
        $this->clock->sleep(3_660);

        self::assertSame([1, 0], new MediaPurge($this->repository, $this->storage, $this->deletions, $this->clock, [$failing])->retryDerivedDeletions());
    }
}
