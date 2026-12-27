<?php

declare(strict_types=1);

namespace Phil\CalendarBundle\Tests\Integration;

use Override;
use Phil\CalendarBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CalendarBundle\Infrastructure\Doctrine\DoctrineAttendanceRepository;
use Phil\CalendarBundle\Infrastructure\Doctrine\DoctrineCalendarChoiceRepository;
use Phil\CalendarBundle\Infrastructure\Doctrine\DoctrineEventRepository;
use Phil\CalendarBundle\Infrastructure\Doctrine\DoctrinePersonalFeedTokenRepository;
use Phil\CalendarBundle\Infrastructure\Doctrine\DoctrineVenueRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The tables on MySQL 8.4 or MariaDB, whose default collations fold case and accents: the identifiers take
 * `utf8mb4_bin`.
 */
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DoctrineAttendanceRepository::class)]
#[CoversClass(DoctrineCalendarChoiceRepository::class)]
#[CoversClass(DoctrineEventRepository::class)]
#[CoversClass(DoctrinePersonalFeedTokenRepository::class)]
#[CoversClass(DoctrineVenueRepository::class)]
#[Group('mysql')]
final class MySqlBinaryKeysTest extends ServerBinaryKeysTestCase
{
    public function testTheIdentifiersAreBinaryOnTheServer(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);

        foreach ([
            'phil_calendar_attendance' => ['member'],
            'phil_calendar_choice' => ['member', 'value'],
            'phil_calendar_event' => ['proposed_by'],
            'phil_calendar_event_host' => ['kind', 'reference'],
            'phil_calendar_feed_token' => ['member'],
            'phil_calendar_venue' => ['listing'],
        ] as $table => $columns) {
            self::assertSame($columns, $entityManager->getConnection()->fetchFirstColumn(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLLATION_NAME = 'utf8mb4_bin' AND DATA_TYPE = 'varchar' ORDER BY COLUMN_NAME",
                [$table],
            ), $table);
        }
    }

    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
