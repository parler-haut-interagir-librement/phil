<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManager;
use Override;
use Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface;
use Phil\SeriesBundle\Domain\Exception\SeriesRuleBroken;
use Phil\SeriesBundle\Domain\Model\Entry;
use Phil\SeriesBundle\Domain\Model\Reading;
use Phil\SeriesBundle\Domain\Model\Season;
use Phil\SeriesBundle\Domain\Model\Series;
use Phil\SeriesBundle\Domain\Model\SeriesStart;
use Phil\SeriesBundle\Domain\ValueObject\Target;
use Phil\SeriesBundle\Infrastructure\Doctrine\DoctrineSeriesRepository;
use Phil\SeriesBundle\Tests\Unit\Fixture\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DoctrineSeriesRepository::class)]
final class DoctrineSeriesRepositoryTest extends RepositoryContract
{
    private EntityManager $entityManager;

    #[Override]
    protected function setUp(): void
    {
        $this->entityManager = Sqlite::entityManager();
    }

    #[Override]
    protected function store(): SeriesRepositoryInterface
    {
        return new DoctrineSeriesRepository($this->entityManager);
    }

    #[Override]
    protected function refresh(): void
    {
        $this->entityManager->clear();
    }

    private function rows(string $table): int
    {
        $count = $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM '.$table);
        self::assertIsNumeric($count);

        return (int) $count;
    }

    public function testEveryInstantIsKeptInUtc(): void
    {
        $types = [];

        foreach ($this->entityManager->getMetadataFactory()->getAllMetadata() as $metadata) {
            foreach ($metadata->fieldMappings as $field => $mapping) {
                if (str_starts_with($mapping->type, 'datetime')) {
                    $types[$metadata->getName().'::'.$field] = $mapping->type;
                }
            }
        }

        self::assertNotSame([], $types);
        self::assertSame(array_fill_keys(array_keys($types), 'datetime_utc_immutable'), $types);
    }

    public function testTheTables(): void
    {
        self::assertSame(
            ['phil_series', 'phil_series_season', 'phil_series_entry', 'phil_series_reading', 'phil_series_start'],
            array_map(fn (string $class): string => $this->entityManager->getClassMetadata($class)->getTableName(), [Series::class, Season::class, Entry::class, Reading::class, SeriesStart::class]),
        );
    }

    public function testATargetOncePerSeries(): void
    {
        $this->entry(self::E1, self::S1, '1', 1);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->entry(self::E2, self::S1, '1', 2);
    }

    public function testAReadingOncePerMemberAndTarget(): void
    {
        $this->reading(self::R1, 'ana', '1');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->reading(self::R2, 'ana', '1');
    }

    public function testAStartOncePerMemberAndSeries(): void
    {
        $this->start(self::T1, 'ana', self::S1);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->start(self::T2, 'ana', self::S1);
    }

    public function testAMemberIsFoundBehindAnotherOneOfTheSameSeriesAndTarget(): void
    {
        $this->start(self::T1, 'Ana', self::S1);
        $this->start(self::T2, 'ana', self::S1);
        $this->reading(self::R1, 'Ana', '1');
        $this->reading(self::R2, 'ana', '1');

        self::assertSame([self::T1, self::T2], [$this->store()->findStart('Ana', self::S1)?->id(), $this->store()->findStart('ana', self::S1)?->id()]);
        self::assertSame([self::R1, self::R2], [$this->store()->findReading('Ana', new Target('lesson', '1'))?->id(), $this->store()->findReading('ana', new Target('lesson', '1'))?->id()]);
    }

    public function testARefusedTransactionSavesNothingAndLeavesTheStoreOpen(): void
    {
        try {
            $this->store()->transactional(function (): never {
                $this->series(self::S1);

                throw SeriesRuleBroken::tooManySeasons(1);
            });
        } catch (SeriesRuleBroken) {
        }

        self::assertTrue($this->entityManager->isOpen());
        self::assertFalse($this->entityManager->getConnection()->isTransactionActive());
        self::assertSame(0, $this->rows('phil_series'));

        $this->refresh();
        $this->series(self::S2);
        $this->refresh();
        self::assertNotNull($this->store()->findSeries(self::S2));
    }

    public function testATransactionSavesWhatWasPendingAtItsEnd(): void
    {
        $this->store()->transactional(function (): void {
            $this->entityManager->persist(new Series(self::S1, 'Course', self::at('2026-12-03')));
        });

        self::assertFalse($this->entityManager->getConnection()->isTransactionActive());
        self::assertSame(1, $this->rows('phil_series'));
    }

    public function testRemovingASeriesAndForgettingSaveWhatWasPendingFirst(): void
    {
        $series = $this->series(self::S1);
        $this->entityManager->persist(new Entry(self::E1, self::S1, new Target('lesson', '1'), 'L', 1, self::at('2026-12-03')));
        $this->store()->removeSeries($series);
        self::assertSame(0, $this->rows('phil_series_entry'));

        $this->entityManager->persist(new Reading(self::R1, 'ana', new Target('lesson', '1'), self::at('2026-12-03')));
        self::assertSame(1, $this->store()->forget('ana'));
        self::assertSame(0, $this->rows('phil_series_reading'));
    }

    public function testRemovingASeriesDetachesItsObjectsOnly(): void
    {
        $series = $this->series(self::S1);
        $season = $this->season(self::P1, self::S1, 1);
        $entry = $this->entry(self::E1, self::S1, '1', 1);
        $start = $this->start(self::T1, 'ana', self::S1);
        $otherEntry = $this->entry(self::E2, self::S2, '1', 1);
        $otherSeason = $this->season(self::P2, self::S2, 1);
        $otherStart = $this->start(self::T2, 'ana', self::S2);
        $reading = $this->reading(self::R1, 'ana', '1');

        $this->store()->removeSeries($series);

        foreach ([$series, $season, $entry, $start] as $gone) {
            self::assertFalse($this->entityManager->contains($gone));
        }

        foreach ([$otherEntry, $otherSeason, $otherStart, $reading] as $kept) {
            self::assertTrue($this->entityManager->contains($kept));
        }
    }

    public function testForgettingDetachesTheMembersObjectsOnly(): void
    {
        $start = $this->start(self::T1, 'ana', self::S1);
        $reading = $this->reading(self::R1, 'ana', '1');
        $other = $this->reading(self::R2, 'bob', '1');
        $otherStart = $this->start(self::T2, 'bob', self::S1);
        $entry = $this->entry(self::E1, self::S1, '1', 1);

        $this->store()->forget('ana');

        self::assertFalse($this->entityManager->contains($start));
        self::assertFalse($this->entityManager->contains($reading));
        self::assertTrue($this->entityManager->contains($other));
        self::assertTrue($this->entityManager->contains($otherStart));
        self::assertTrue($this->entityManager->contains($entry));
    }
}
