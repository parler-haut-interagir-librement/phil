<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Benchmark;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\Bench\Attribute\Groups;
use Phil\SeriesBundle\Application\ReadingTracker;
use Phil\SeriesBundle\Application\SeriesNavigation;
use Phil\SeriesBundle\Domain\Enum\Unlock;
use Phil\SeriesBundle\Domain\Model\Entry;
use Phil\SeriesBundle\Domain\Model\Reading;
use Phil\SeriesBundle\Domain\Model\Season;
use Phil\SeriesBundle\Domain\Model\Series;
use Phil\SeriesBundle\Domain\Model\SeriesStart;
use Phil\SeriesBundle\Domain\ValueObject\Target;
use Phil\SeriesBundle\Infrastructure\Doctrine\DoctrineSeriesRepository;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Uid\Ulid;

/**
 * The reads of a page of a course, over the Doctrine store on SQLite in memory: a series opened by drip of 1,000
 * entries in 10 seasons, of which the member read 500 — its table of contents, the previous and next entries of one of
 * them, and the member's progress.
 */
#[Groups('series-bundle')]
final readonly class SeriesBundleBench
{
    private SeriesNavigation $navigation;

    private ReadingTracker $reading;

    private EntityManager $entityManager;

    private string $seriesId;

    public function __construct()
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model']);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);
        new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());

        $clock = new MockClock('2026-12-03 10:00:00 UTC');
        $repository = new DoctrineSeriesRepository($this->entityManager);
        $this->navigation = new SeriesNavigation($repository, $clock);
        $this->reading = new ReadingTracker($repository, $clock);

        $now = new DateTimeImmutable('2026-12-03 10:00:00 UTC');
        $series = new Series(new Ulid()->toBase32(), 'Course', $now);
        $series->unlockBy(Unlock::Drip, 'P1D');

        $this->entityManager->persist($series);
        $this->seriesId = $series->id();
        $this->entityManager->persist(new SeriesStart(new Ulid()->toBase32(), 'member-1', $series->id(), $now->modify('-600 days')));

        for ($s = 0; $s < 10; ++$s) {
            $season = new Season(new Ulid()->toBase32(), $series->id(), 'Part '.($s + 1), $s + 1, $now);
            $this->entityManager->persist($season);

            for ($i = 0; $i < 100; ++$i) {
                $position = $s * 100 + $i + 1;
                $entry = new Entry(new Ulid()->toBase32(), $series->id(), new Target('lesson', (string) $position), 'Lesson '.$position, $position, $now);
                $entry->place($position, $season->id());
                $this->entityManager->persist($entry);

                if ($position <= 500) {
                    $this->entityManager->persist(new Reading(new Ulid()->toBase32(), 'member-1', new Target('lesson', (string) $position), $now));
                }
            }
        }

        $this->entityManager->flush();
        $this->entityManager->clear();
    }

    public function benchTheTableOfContents(): void
    {
        $this->navigation->tableOfContents($this->seriesId);
        $this->entityManager->clear();
    }

    public function benchPreviousAndNext(): void
    {
        $this->navigation->neighbours($this->seriesId, new Target('lesson', '501'));
        $this->entityManager->clear();
    }

    public function benchTheProgressOfAMember(): void
    {
        $this->reading->progress('member-1', $this->seriesId);
        $this->entityManager->clear();
    }
}
