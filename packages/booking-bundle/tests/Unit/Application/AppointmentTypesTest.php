<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Application;

use Phil\BookingBundle\Application\AppointmentTypes;
use Phil\BookingBundle\Application\Exception\AppointmentRefused;
use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\BookingBundle\Domain\ValueObject\AppointmentType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AppointmentTypes::class)]
#[CoversClass(AppointmentRefused::class)]
final class AppointmentTypesTest extends TestCase
{
    public function testTheConfigurationGivesTheTypesAndTheirPolicies(): void
    {
        $types = AppointmentTypes::fromConfiguration([
            'consultation' => ['resource' => 'room-1', 'durations' => [30, 60], 'step' => 15, 'cancellation' => ['notice' => 1440, 'late_fee' => '25.00', 'no_show_fee' => '40', 'currency' => 'CAD', 'reschedulable' => false]],
            'suivi' => ['resource' => 'room-2', 'durations' => [15], 'step' => null, 'cancellation' => ['notice' => 0, 'late_fee' => null, 'no_show_fee' => null, 'currency' => 'EUR', 'reschedulable' => true]],
        ]);

        $consultation = $types->get('consultation');
        self::assertSame(['room-1', [30, 60], 15, 1440, false], [$consultation->resourceId, $consultation->durations, $consultation->step, $consultation->cancellation->noticeMinutes, $consultation->cancellation->reschedulable]);
        self::assertSame(['2500', 'CAD'], [(string) $consultation->cancellation->lateCancellationFee?->minorUnits, $consultation->cancellation->lateCancellationFee?->currency->code]);
        self::assertSame(4000, $consultation->cancellation->noShowFee?->minorUnits);

        $suivi = $types->get('suivi');
        self::assertNull($suivi->step);
        self::assertNull($suivi->cancellation->lateCancellationFee);
        self::assertNull($suivi->cancellation->noShowFee);
        self::assertTrue($suivi->cancellation->reschedulable);
        self::assertSame(['consultation', 'suivi'], array_map(static fn (AppointmentType $type): string => $type->id, $types->all()));
    }

    public function testANumericIdentifierIsKeptAsText(): void
    {
        self::assertSame('42', AppointmentTypes::fromConfiguration([42 => ['resource' => 'room-1', 'durations' => [30], 'step' => null, 'cancellation' => ['notice' => 0, 'late_fee' => null, 'no_show_fee' => null, 'currency' => 'CAD', 'reschedulable' => true]]])->get('42')->id);
    }

    public function testAFeeThatIsNotOneIsRefused(): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessageMatches('/^The appointment type "consultation" has a fee that is not one: ./');

        AppointmentTypes::fromConfiguration(['consultation' => ['resource' => 'room-1', 'durations' => [30], 'step' => null, 'cancellation' => ['notice' => 0, 'late_fee' => null, 'no_show_fee' => 'forty', 'currency' => 'CAD', 'reschedulable' => true]]]);
    }

    public function testACurrencyThatIsNotOneIsRefused(): void
    {
        $this->expectException(InvalidDefinition::class);

        AppointmentTypes::fromConfiguration(['consultation' => ['resource' => 'room-1', 'durations' => [30], 'step' => null, 'cancellation' => ['notice' => 0, 'late_fee' => '1.00', 'no_show_fee' => null, 'currency' => 'XXZ', 'reschedulable' => true]]]);
    }

    public function testTwoTypesShareNoIdentifier(): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessageIs('Two appointment types are named "consultation".');

        new AppointmentTypes(new AppointmentType('consultation', 'room-1', [30]), new AppointmentType('consultation', 'room-2', [30]));
    }

    public function testAnUnknownTypeIsRefused(): void
    {
        $this->expectException(AppointmentRefused::class);
        $this->expectExceptionMessageIs('No appointment type "é'.str_repeat('x', 63).'".');

        new AppointmentTypes()->get('é'.str_repeat('x', 70));
    }
}
