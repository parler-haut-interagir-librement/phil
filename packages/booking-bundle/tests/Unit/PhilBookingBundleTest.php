<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit;

use Phil\BookingBundle\Application\Appointments;
use Phil\BookingBundle\Application\AppointmentTypes;
use Phil\BookingBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\BookingBundle\PhilBookingBundle;
use Phil\ReservationBundle\Application\Reservations;
use Phil\ReservationBundle\Domain\Contract\ReservationRepository;
use Phil\ReservationBundle\Domain\Contract\ResourceRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilBookingBundle::class)]
final class PhilBookingBundleTest extends TestCase
{
    public function testTheConfigurationIsEnabledByDefault(): void
    {
        self::assertTrue($this->load([])->getParameter('phil_booking.enabled'));
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_booking.enabled'));
        self::assertFalse($container->hasDefinition(Appointments::class));
        self::assertFalse($container->hasDefinition(AppointmentTypes::class));
    }

    public function testTheServicesUseTheReservationsWithoutACommerceSide(): void
    {
        $container = $this->load([]);
        $types = $container->getDefinition(AppointmentTypes::class);
        $appointments = $container->getDefinition(Appointments::class);

        self::assertSame(['doctrine.event_listener' => [['event' => 'loadClassMetadata']]], $container->getDefinition(BinaryKeysListener::class)->getTags());
        self::assertSame([AppointmentTypes::class, 'fromConfiguration'], $types->getFactory());
        self::assertSame([[]], $types->getArguments());
        self::assertTrue($types->isPublic());
        self::assertTrue($appointments->isPublic());
        self::assertEquals([new Reference(Reservations::class), new Reference(ReservationRepository::class), new Reference(ResourceRepository::class), new Reference(AppointmentTypes::class), new Reference('clock'), null, null], $appointments->getArguments());
    }

    public function testATypeTakesTheDefaultsOfItsPolicy(): void
    {
        $container = $this->load([['charges' => 'app.charges', 'appointment_types' => ['consultation' => ['resource' => 'room-1', 'durations' => [30, 60]]]]]);

        self::assertSame([['consultation' => ['resource' => 'room-1', 'durations' => [30, 60], 'step' => null, 'cancellation' => ['notice' => 0, 'late_fee' => null, 'no_show_fee' => null, 'currency' => 'CAD', 'reschedulable' => true]]]], $container->getDefinition(AppointmentTypes::class)->getArguments());
        self::assertEquals(new Reference('app.charges'), $container->getDefinition(Appointments::class)->getArgument(5));
    }

    public function testATypeOffersALength(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['appointment_types' => ['consultation' => ['resource' => 'room-1', 'durations' => []]]]]);
    }

    public function testANoticeOfZeroIsTaken(): void
    {
        $container = $this->load([['appointment_types' => ['consultation' => ['resource' => 'room-1', 'durations' => [30], 'cancellation' => ['notice' => 0]]]]]);

        self::assertSame([['consultation' => ['resource' => 'room-1', 'durations' => [30], 'cancellation' => ['notice' => 0, 'late_fee' => null, 'no_show_fee' => null, 'currency' => 'CAD', 'reschedulable' => true], 'step' => null]]], $container->getDefinition(AppointmentTypes::class)->getArguments());
    }

    public function testATypeChoosesTheStepOfItsStarts(): void
    {
        $container = $this->load([['appointment_types' => ['consultation' => ['resource' => 'room-1', 'durations' => [30], 'step' => 15]]]]);

        self::assertSame([['consultation' => ['resource' => 'room-1', 'durations' => [30], 'step' => 15, 'cancellation' => ['notice' => 0, 'late_fee' => null, 'no_show_fee' => null, 'currency' => 'CAD', 'reschedulable' => true]]]], $container->getDefinition(AppointmentTypes::class)->getArguments());
    }

    public function testAStepOfAMinuteOrOfADayIsTaken(): void
    {
        $container = $this->load([['appointment_types' => [
            'court' => ['resource' => 'room-1', 'durations' => [30], 'step' => 1],
            'long' => ['resource' => 'room-1', 'durations' => [30], 'step' => 1440],
        ]]]);

        $policy = ['notice' => 0, 'late_fee' => null, 'no_show_fee' => null, 'currency' => 'CAD', 'reschedulable' => true];
        self::assertSame([[
            'court' => ['resource' => 'room-1', 'durations' => [30], 'step' => 1, 'cancellation' => $policy],
            'long' => ['resource' => 'room-1', 'durations' => [30], 'step' => 1440, 'cancellation' => $policy],
        ]], $container->getDefinition(AppointmentTypes::class)->getArguments());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function stepsOutOfRange(): iterable
    {
        yield 'zero' => [0];
        yield 'longer than a day' => [1441];
    }

    #[DataProvider('stepsOutOfRange')]
    public function testAStepIsFromAMinuteToADay(int $step): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['appointment_types' => ['consultation' => ['resource' => 'room-1', 'durations' => [30], 'step' => $step]]]]);
    }

    public function testANoticeIsNotNegative(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['appointment_types' => ['consultation' => ['resource' => 'room-1', 'durations' => [30], 'cancellation' => ['notice' => -1]]]]]);
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_booking', $this->extension()->getAlias());
    }

    public function testADashOfAnIdentifierIsKept(): void
    {
        $container = $this->load([['appointment_types' => ['first-visit' => ['resource' => 'r', 'durations' => [30]]]]]);

        self::assertSame(['first-visit'], array_keys((array) $container->getDefinition(AppointmentTypes::class)->getArgument(0)));
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilBookingBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
