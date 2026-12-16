<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplay\Tests\Unit;

use DateTimeZone;
use Phil\TimezoneDisplay\Exception\InvalidTimeZone;
use Phil\TimezoneDisplay\ReportedTimeZone;
use Phil\TimezoneDisplay\TimeZoneOffer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TimeZoneOffer::class)]
#[CoversClass(InvalidTimeZone::class)]
#[UsesClass(ReportedTimeZone::class)]
final class TimeZoneOfferTest extends TestCase
{
    public function testTheZoneIsOfferedOnlyToAnAccountWithoutOneThatHasNotDeclined(): void
    {
        $offer = new TimeZoneOffer();

        self::assertTrue($offer->shouldOffer(null, false));
        self::assertFalse($offer->shouldOffer(null, true));
        self::assertFalse($offer->shouldOffer(new DateTimeZone('America/Toronto'), false));
        self::assertFalse($offer->shouldOffer(new DateTimeZone('America/Toronto'), true));
    }

    public function testAnAcceptedZoneIsGivenBackToSave(): void
    {
        self::assertSame('Europe/Paris', new TimeZoneOffer()->accept('Europe/Paris')->getName());
    }

    public function testAFormWithoutAZoneNameIsRefused(): void
    {
        $this->expectException(InvalidTimeZone::class);
        $this->expectExceptionMessageIs('The time zone sent is not an IANA time zone name, such as America/Toronto.');

        new TimeZoneOffer()->accept("GMT-5 (heure normale de l'Est)");
    }
}
