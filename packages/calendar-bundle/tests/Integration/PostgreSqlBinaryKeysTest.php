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
 * The tables on PostgreSQL 17, whose default collation is deterministic: the columns keep it and still tell the
 * identifiers apart.
 */
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DoctrineAttendanceRepository::class)]
#[CoversClass(DoctrineCalendarChoiceRepository::class)]
#[CoversClass(DoctrineEventRepository::class)]
#[CoversClass(DoctrinePersonalFeedTokenRepository::class)]
#[CoversClass(DoctrineVenueRepository::class)]
#[Group('postgresql')]
final class PostgreSqlBinaryKeysTest extends ServerBinaryKeysTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
