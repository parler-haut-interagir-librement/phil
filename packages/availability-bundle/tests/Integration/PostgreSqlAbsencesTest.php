<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Tests\Integration;

use Override;
use Phil\AvailabilityBundle\Application\Absences;
use Phil\AvailabilityBundle\Application\AvailabilityPurge;
use Phil\AvailabilityBundle\Application\AwayNotice;
use Phil\AvailabilityBundle\Application\AwayNotices;
use Phil\AvailabilityBundle\Application\Exception\AbsenceConflict;
use Phil\AvailabilityBundle\Application\FeedOverview;
use Phil\AvailabilityBundle\Application\HolidayCalendars;
use Phil\AvailabilityBundle\Application\HolidayFeeds;
use Phil\AvailabilityBundle\Application\SpecialDates;
use Phil\AvailabilityBundle\Application\StoredResourceHours;
use Phil\AvailabilityBundle\Infrastructure\Doctrine\DoctrineAbsenceBook;
use Phil\AvailabilityBundle\Infrastructure\Doctrine\DoctrineAbsenceRepository;
use Phil\AvailabilityBundle\Infrastructure\Doctrine\DoctrineDateRepository;
use Phil\AvailabilityBundle\Infrastructure\Doctrine\DoctrineFeedStates;
use Phil\AvailabilityBundle\Infrastructure\Doctrine\DoctrineProfileRepository;
use Phil\AvailabilityBundle\Infrastructure\Doctrine\MappingListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

#[CoversClass(Absences::class)]
#[CoversClass(SpecialDates::class)]
#[CoversClass(StoredResourceHours::class)]
#[CoversClass(AwayNotices::class)]
#[CoversClass(HolidayFeeds::class)]
#[CoversClass(AvailabilityPurge::class)]
#[CoversClass(HolidayCalendars::class)]
#[CoversClass(AwayNotice::class)]
#[CoversClass(FeedOverview::class)]
#[CoversClass(DoctrineAbsenceBook::class)]
#[CoversClass(DoctrineAbsenceRepository::class)]
#[CoversClass(DoctrineDateRepository::class)]
#[CoversClass(DoctrineFeedStates::class)]
#[CoversClass(DoctrineProfileRepository::class)]
#[CoversClass(MappingListener::class)]
#[CoversClass(AbsenceConflict::class)]
#[Group('postgresql')]
final class PostgreSqlAbsencesTest extends ServerTestCase
{
    #[Override]
    protected function environment(): string
    {
        return 'postgresql';
    }
}
