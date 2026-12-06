<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use DateTimeZone;
use Phil\CommerceLogisticsBundle\Application\Shipments;
use Phil\CommerceLogisticsBundle\Application\Stock;
use Phil\CommerceLogisticsBundle\Domain\Event\ShipmentTracked;
use Phil\CommerceLogisticsBundle\Domain\Model\Shipment;
use Phil\CommerceLogisticsBundle\Tests\Unit\Support\InMemoryLogistics;
use Phil\CommerceLogisticsBundle\Tests\Unit\Support\RecordingDispatcher;
use Phil\CommerceLogisticsBundle\Tests\Unit\Support\SwitchableAuthorization;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * VA03: a parcel dropped off at the post office counter gets its tracking number from the receipt, after it left.
 */
#[CoversClass(Shipments::class)]
#[CoversClass(Shipment::class)]
#[CoversClass(ShipmentTracked::class)]
final class ShipmentTrackingTest extends TestCase
{
    private DateTimeImmutable $at;

    protected function setUp(): void
    {
        $this->at = new DateTimeImmutable('2026-12-06T10:00:00-05:00');
    }

    public function testTheReceiptsNumberIsEnteredAfterTheDropOff(): void
    {
        $repository = new InMemoryLogistics();
        $dispatcher = new RecordingDispatcher();
        $shipments = new Shipments(new Stock($repository, $repository), $repository, new SwitchableAuthorization(), dispatcher: $dispatcher);
        $shipment = Shipment::of('1', ['product:GAME' => 2], $this->at, 'Canada Post');

        self::assertSame([false, null, null], [$shipment->isTracked(), $shipment->tracking, $shipment->trackedAt]);

        $counter = $this->at->modify('+3 hours');
        self::assertSame($shipment, $shipments->track($shipment, '7023210039414604', $counter));

        self::assertSame([true, '7023210039414604', $counter, 'Canada Post', $this->at], [$shipment->isTracked(), $shipment->tracking, $shipment->trackedAt, $shipment->carrier, $shipment->shippedAt]);
        self::assertCount(1, $dispatcher->events);
        $event = $dispatcher->events[0];
        self::assertInstanceOf(ShipmentTracked::class, $event);
        self::assertSame([$shipment->id, '1', '2026-12-06T18:00:00+00:00', 'UTC'], [$event->shipmentId, $event->orderNumber, $event->occurredAt()->format(\DATE_ATOM), $event->occurredAt()->getTimezone()->getName()]);
    }

    public function testANumberIsNeverReplaced(): void
    {
        $repository = new InMemoryLogistics();
        $dispatcher = new RecordingDispatcher();
        $shipments = new Shipments(new Stock($repository, $repository), $repository, new SwitchableAuthorization(), dispatcher: $dispatcher);
        $shipment = Shipment::of('1', ['product:GAME' => 1], $this->at, 'Canada Post', 'CP123');

        try {
            $shipments->track($shipment, 'CP456', $this->at);
            self::fail('A tracking number was replaced.');
        } catch (InvalidValue $invalidValue) {
            self::assertSame(\sprintf('The shipment %s already has its tracking number.', $shipment->id), $invalidValue->getMessage());
        }

        self::assertSame(['CP123', []], [$shipment->tracking, $dispatcher->events]);
    }

    public function testAShipmentThatLeavesWithItsNumberIsTrackedWhenItLeaves(): void
    {
        $shipment = Shipment::of('1', ['product:GAME' => 1], $this->at, null, 'CP123');
        $forced = Shipment::forced('1', ['product:GAME' => 1], $this->at, 'staff-1', 'Salon', null, 'CP124');
        $untracked = Shipment::forced('1', ['product:GAME' => 1], $this->at, 'staff-1', 'Salon');

        self::assertSame([true, $this->at, true, $this->at, 'CP124', false, null], [$shipment->isTracked(), $shipment->trackedAt, $forced->isTracked(), $forced->trackedAt, $forced->tracking, $untracked->isTracked(), $untracked->trackedAt]);

        // Without an event dispatcher, the number is entered all the same.
        $repository = new InMemoryLogistics();
        new Shipments(new Stock($repository, $repository), $repository, new SwitchableAuthorization())->track($untracked, 'CP125', $this->at->modify('+1 hour'));
        self::assertSame(['CP125', 'staff-1'], [$untracked->tracking, $untracked->forcedBy]);
    }

    #[TestWith(['CP 1'])]
    #[TestWith([''])]
    #[TestWith(["CP1\n"])]
    public function testTheNumberEnteredLaterIsChecked(string $tracking): void
    {
        $shipment = Shipment::of('1', ['product:GAME' => 1], $this->at);

        try {
            $shipment->track($tracking, $this->at);
            self::fail('A bad tracking number was entered.');
        } catch (InvalidValue $invalidValue) {
            self::assertSame('A tracking number is 1 to 128 visible ASCII characters.', $invalidValue->getMessage());
        }

        self::assertSame([null, null], [$shipment->tracking, $shipment->trackedAt]);
    }

    public function testTheLongestNumberIsEntered(): void
    {
        $shipment = Shipment::of('1', ['product:GAME' => 1], $this->at);
        $shipment->track(str_repeat('t', 128), new DateTimeImmutable('2026-12-06T12:00:00', new DateTimeZone('America/Toronto')));

        self::assertSame(128, \strlen((string) $shipment->tracking));
    }
}
