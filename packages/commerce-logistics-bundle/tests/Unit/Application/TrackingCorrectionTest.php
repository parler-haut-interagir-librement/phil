<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\CommerceLogisticsBundle\Application\Shipments;
use Phil\CommerceLogisticsBundle\Application\Stock;
use Phil\CommerceLogisticsBundle\Domain\Delivery\TrackingCorrection;
use Phil\CommerceLogisticsBundle\Domain\Event\ShipmentTrackingCorrected;
use Phil\CommerceLogisticsBundle\Domain\Model\Shipment;
use Phil\CommerceLogisticsBundle\Tests\Unit\Support\InMemoryLogistics;
use Phil\CommerceLogisticsBundle\Tests\Unit\Support\RecordingDispatcher;
use Phil\CommerceLogisticsBundle\Tests\Unit\Support\SwitchableAuthorization;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * VA03, after the drop-off: a wrong tracking number is replaced, never silently.
 */
#[CoversClass(Shipments::class)]
#[CoversClass(Shipment::class)]
#[CoversClass(TrackingCorrection::class)]
#[CoversClass(ShipmentTrackingCorrected::class)]
final class TrackingCorrectionTest extends TestCase
{
    private DateTimeImmutable $at;

    protected function setUp(): void
    {
        $this->at = new DateTimeImmutable('2026-12-06T10:00:00-05:00');
    }

    public function testAWrongNumberIsReplacedAndTheCorrectionKept(): void
    {
        $dispatcher = new RecordingDispatcher();
        $shipments = $this->shipments($dispatcher);
        $shipment = Shipment::of('1', ['product:GAME' => 2], $this->at, 'Canada Post');
        $shipments->track($shipment, '7023210039414640', $this->at->modify('+3 hours'));

        self::assertSame([], $shipment->trackingCorrections());

        $first = $shipments->correctTracking($shipment, '7023210039414604', $this->at->modify('+4 hours'), 'staff-1', 'Chiffres inversés');
        $second = $shipments->correctTracking($shipment, 'CP999', new DateTimeImmutable('2026-12-06T15:00:00.5-05:00'), 'staff-2', 'Étiquette d’un autre colis');

        $expected = [
            new TrackingCorrection('7023210039414640', '7023210039414604', new DateTimeImmutable('2026-12-06T19:00:00+00:00'), 'staff-1', 'Chiffres inversés'),
            new TrackingCorrection('7023210039414604', 'CP999', new DateTimeImmutable('2026-12-06T20:00:00+00:00'), 'staff-2', 'Étiquette d’un autre colis'),
        ];
        self::assertEquals($expected, $shipment->trackingCorrections());
        self::assertEquals($expected, [$first, $second]);
        self::assertSame('+00:00', $first->at->format('P'));
        self::assertSame(['CP999', '2026-12-06T15:00:00.500000-05:00', true], [$shipment->tracking, $shipment->trackedAt?->format('Y-m-d\\TH:i:s.uP'), $shipment->isTracked()]);

        self::assertCount(3, $dispatcher->events);
        $event = $dispatcher->events[1];
        self::assertInstanceOf(ShipmentTrackingCorrected::class, $event);
        self::assertSame([$shipment->id, '1', '2026-12-06T19:00:00+00:00', 'UTC'], [$event->shipmentId, $event->orderNumber, $event->occurredAt()->format(\DATE_ATOM), $event->occurredAt()->getTimezone()->getName()]);
    }

    public function testWithoutADispatcherTheCorrectionIsKeptAllTheSame(): void
    {
        $repository = new InMemoryLogistics();
        $shipment = Shipment::of('1', ['product:GAME' => 1], $this->at, null, 'CP123');

        new Shipments(new Stock($repository, $repository), $repository, new SwitchableAuthorization())->correctTracking($shipment, 'CP124', $this->at, 'staff-1', 'Faute de frappe');

        self::assertSame(['CP124', 1], [$shipment->tracking, \count($shipment->trackingCorrections())]);
    }

    public function testANumberNotYetEnteredIsNotCorrected(): void
    {
        $dispatcher = new RecordingDispatcher();
        $shipment = Shipment::of('1', ['product:GAME' => 1], $this->at);

        $this->assertRefused(\sprintf('The shipment %s has no tracking number to correct: track() enters it.', $shipment->id), fn (): TrackingCorrection => $this->shipments($dispatcher)->correctTracking($shipment, 'CP123', $this->at, 'staff-1', 'Reçu'));
        self::assertSame([null, null, [], []], [$shipment->tracking, $shipment->trackedAt, $shipment->trackingCorrections(), $dispatcher->events]);
    }

    public function testTheSameNumberIsNotACorrection(): void
    {
        $shipment = Shipment::of('1', ['product:GAME' => 1], $this->at, null, 'CP123');

        $this->assertRefused(\sprintf('The shipment %s already has the tracking number CP123.', $shipment->id), fn (): TrackingCorrection => $shipment->correctTracking('CP123', $this->at, 'staff-1', 'Reçu'));
        self::assertSame([], $shipment->trackingCorrections());
    }

    #[TestWith(['CP 1', 'staff-1', 'Reçu', 'A tracking number is 1 to 128 visible ASCII characters.'])]
    #[TestWith(['CP124', 'staff-1', ' ', 'A tracking correction has a reason: 1 to 255 characters on one line.'])]
    #[TestWith(['CP124', 'staff-1', "Reçu\nfaux", 'A tracking correction has a reason: 1 to 255 characters on one line.'])]
    public function testTheCorrectionIsChecked(string $tracking, string $actor, string $reason, string $message): void
    {
        $shipment = Shipment::of('1', ['product:GAME' => 1], $this->at, null, 'CP123');

        $this->assertRefused($message, fn (): TrackingCorrection => $shipment->correctTracking($tracking, $this->at->modify('+1 hour'), $actor, $reason));
        self::assertSame(['CP123', $this->at, []], [$shipment->tracking, $shipment->trackedAt, $shipment->trackingCorrections()]);
    }

    public function testTheActorIsChecked(): void
    {
        $shipment = Shipment::of('1', ['product:GAME' => 1], $this->at, null, 'CP123');

        try {
            $shipment->correctTracking('CP124', $this->at, '', 'Reçu');
            self::fail('A correction without an actor was kept.');
        } catch (InvalidValue) {
            self::assertSame(['CP123', []], [$shipment->tracking, $shipment->trackingCorrections()]);
        }
    }

    public function testTheLongestReasonIsKept(): void
    {
        $shipment = Shipment::of('1', ['product:GAME' => 1], $this->at, null, 'CP123');

        self::assertSame(str_repeat('é', 255), $shipment->correctTracking('CP124', $this->at, 'staff-1', str_repeat('é', 255))->reason);
        $this->assertRefused('A tracking correction has a reason: 1 to 255 characters on one line.', fn (): TrackingCorrection => $shipment->correctTracking('CP125', $this->at, 'staff-1', str_repeat('é', 256)));
    }

    private function shipments(RecordingDispatcher $dispatcher): Shipments
    {
        $repository = new InMemoryLogistics();

        return new Shipments(new Stock($repository, $repository), $repository, new SwitchableAuthorization(), dispatcher: $dispatcher);
    }

    /**
     * @param callable(): TrackingCorrection $correct
     */
    private function assertRefused(string $message, callable $correct): void
    {
        try {
            $correct();
            self::fail('A correction was kept: '.$message);
        } catch (InvalidValue $invalidValue) {
            self::assertSame($message, $invalidValue->getMessage());
        }
    }
}
