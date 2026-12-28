<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Integration;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\SeriesBundle\Domain\Model\Reading;
use Phil\SeriesBundle\Domain\ValueObject\Target;
use Phil\SeriesBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\SeriesBundle\Infrastructure\Doctrine\DoctrineSeriesRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The tables on MySQL 8.4 or MariaDB, whose default collations fold case and accents: the identifiers take
 * `utf8mb4_bin`.
 */
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DoctrineSeriesRepository::class)]
#[Group('mysql')]
final class MySqlBinaryKeysTest extends ServerBinaryKeysTestCase
{
    public function testTheIdentifiersAreBinaryOnTheServer(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);

        foreach ([
            'phil_series_entry' => ['target_id'],
            'phil_series_reading' => ['member', 'target_id'],
            'phil_series_start' => ['member'],
        ] as $table => $columns) {
            self::assertSame($columns, $entityManager->getConnection()->fetchFirstColumn(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLLATION_NAME = 'utf8mb4_bin' AND DATA_TYPE = 'varchar' ORDER BY COLUMN_NAME",
                [$table],
            ), $table);
        }
    }

    public function testTheSecondOfTwoMembersThatDifferByAFinalSpaceIsRefusedAndNeverTakesTheReadingOfTheFirst(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);
        $series = new DoctrineSeriesRepository($entityManager);
        $series->saveReading(new Reading('01JKT0000000000000000000A1', 'ann', new Target('article', 'A'), $this->at('2026-12-01')));
        self::assertNull($series->findReading('ann ', new Target('article', 'A')));

        $this->expectException(UniqueConstraintViolationException::class);
        $series->saveReading(new Reading('01JKT0000000000000000000A2', 'ann ', new Target('article', 'A'), $this->at('2026-12-01')));
    }

    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
