<?php

declare(strict_types=1);

namespace Phil\LandingPages\Tests\Unit;

use DateTimeImmutable;
use Phil\LandingPages\Exception\InvalidLandingPage;
use Phil\LandingPages\PageState;
use Phil\LandingPages\Schedule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Schedule::class)]
#[CoversClass(PageState::class)]
#[CoversClass(InvalidLandingPage::class)]
final class ScheduleTest extends TestCase
{
    public function testAPageWithoutScheduleIsAlwaysLive(): void
    {
        self::assertSame(PageState::Live, new Schedule()->stateAt(new DateTimeImmutable('1970-01-01')));
    }

    public function testAPageIsLiveFromItsPublicationUpToItsExpiry(): void
    {
        $schedule = new Schedule(new DateTimeImmutable('2027-01-01T09:00:00-05:00'), new DateTimeImmutable('2027-03-01T00:00:00-05:00'));

        self::assertSame(PageState::Scheduled, $schedule->stateAt(new DateTimeImmutable('2027-01-01T08:59:59-05:00')));
        self::assertSame(PageState::Live, $schedule->stateAt(new DateTimeImmutable('2027-01-01T14:00:00+00:00')));
        self::assertSame(PageState::Live, $schedule->stateAt(new DateTimeImmutable('2027-02-28T23:59:59-05:00')));
        self::assertSame(PageState::Expired, $schedule->stateAt(new DateTimeImmutable('2027-03-01T05:00:00+00:00')));
    }

    public function testEitherEndIsOptional(): void
    {
        $moment = new DateTimeImmutable('2027-01-01');

        self::assertSame(PageState::Live, new Schedule($moment)->stateAt($moment));
        self::assertSame(PageState::Live, new Schedule(expiresAt: $moment)->stateAt($moment->modify('-1 second')));
        self::assertSame(PageState::Expired, new Schedule(expiresAt: $moment)->stateAt($moment));
    }

    public function testAPageExpiresAfterItIsPublished(): void
    {
        $moment = new DateTimeImmutable('2027-01-01');
        self::assertSame($moment, new Schedule($moment->modify('-1 second'), $moment)->expiresAt);

        $this->expectExceptionObject(InvalidLandingPage::because('A page expires after it is published.'));

        new Schedule($moment, $moment);
    }
}
