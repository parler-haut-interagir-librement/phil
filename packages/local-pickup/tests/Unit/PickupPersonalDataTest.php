<?php

declare(strict_types=1);

namespace Phil\LocalPickup\Tests\Unit;

use DateTimeInterface;
use Phil\LocalPickup\ArrivalSource;
use Phil\LocalPickup\Exception\InvalidPickup;
use Phil\LocalPickup\HandOver;
use Phil\LocalPickup\Memory\InMemoryHandOverLog;
use Phil\LocalPickup\Memory\InMemoryPickups;
use Phil\LocalPickup\Pickup;
use Phil\LocalPickup\PickupPersonalData;
use Phil\LocalPickup\PickupService;
use Phil\LocalPickup\Tests\Support\Fixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PickupPersonalData::class)]
final class PickupPersonalDataTest extends TestCase
{
    public function testACustomerWithoutPickupsExportsNothing(): void
    {
        self::assertSame([], new PickupPersonalData(new InMemoryPickups(), new InMemoryHandOverLog())->export('customer-7'));
    }

    public function testItExportsThePickupsAndHandOversOfTheCustomer(): void
    {
        [$pickups, $log] = $this->stores();

        self::assertSame([
            'pickups' => [
                ['order' => 'WEB-1', 'point' => 'Main store', 'slot' => '2026-11-24T14:00:00-05:00', 'state' => 'preparing', 'collector' => 'Élise Tremblay', 'service' => 'counter', 'placed_at' => '2026-11-24T09:00:00-05:00', 'ready_at' => null, 'hold_until' => null, 'arrived_at' => null, 'arrival' => null, 'ended_at' => null],
                ['order' => 'WEB-3', 'point' => 'Main store', 'slot' => '2026-11-24T15:00:00-05:00', 'state' => 'preparing', 'collector' => null, 'service' => 'counter', 'placed_at' => '2026-11-24T09:00:00-05:00', 'ready_at' => null, 'hold_until' => null, 'arrived_at' => null, 'arrival' => null, 'ended_at' => null],
            ],
            'hand_overs' => [
                ['order' => 'WEB-0', 'at' => '2026-11-20T14:05:00-05:00', 'collector' => 'Sam', 'point' => 'store-main', 'designated' => 'Sam Roy'],
            ],
        ], new PickupPersonalData($pickups, $log)->export('customer-7'));
    }

    public function testItExportsHowACurbsidePickupWentAndNoStaff(): void
    {
        $pickups = new InMemoryPickups();
        $pickup = Pickup::place('WEB-4', 'customer-7', Fixture::point()->agreed(), Fixture::slot('2026-11-24 14:00'), Fixture::at('2026-11-24 09:00'), null, PickupService::Curbside);
        $pickup->ready(Fixture::at('2026-11-24 11:30'));
        $pickup->arrive(ArrivalSource::Manual, Fixture::at('2026-11-24 14:10'));
        $pickup->pickUp(Fixture::at('2026-11-24 14:15'));

        $pickups->save($pickup);

        $export = new PickupPersonalData($pickups, $this->stores()[1])->export('customer-7');

        self::assertSame([
            'order' => 'WEB-4',
            'point' => 'Main store',
            'slot' => '2026-11-24T14:00:00-05:00',
            'state' => 'picked_up',
            'collector' => null,
            'service' => 'curbside',
            'placed_at' => '2026-11-24T09:00:00-05:00',
            'ready_at' => '2026-11-24T11:30:00-05:00',
            'hold_until' => $pickup->holdUntil?->format(DateTimeInterface::ATOM),
            'arrived_at' => '2026-11-24T14:10:00-05:00',
            'arrival' => 'manual',
            'ended_at' => '2026-11-24T14:15:00-05:00',
        ], $export['pickups'][0] ?? null);
        self::assertNotNull($pickup->holdUntil);
        self::assertStringNotContainsString('staff-3', json_encode($export, \JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('counter-1', json_encode($export, \JSON_THROW_ON_ERROR));
    }

    public function testItErasesTheCollectorsNamesAndKeepsTheRest(): void
    {
        [$pickups, $log] = $this->stores();
        $data = new PickupPersonalData($pickups, $log);

        self::assertSame(['pickups' => 'redacted', 'pickup_hand_overs' => 'redacted'], $data->erase('customer-7'));
        self::assertSame(['pickups' => 'redacted', 'pickup_hand_overs' => 'redacted'], $data->erase('customer-7'), 'An erasure runs again.');

        self::assertNull($pickups->find('WEB-1')?->collector);
        self::assertSame('Alex', $pickups->find('WEB-2')?->collector);
        self::assertNull($log->all()[0]->collector);
        self::assertNull($log->all()[0]->designated);
        self::assertSame('WEB-0', $log->all()[0]->order);
        self::assertSame('Alex', $log->all()[1]->collector);
    }

    public function testItRefusesACustomerOutOfShape(): void
    {
        $data = new PickupPersonalData(new InMemoryPickups(), new InMemoryHandOverLog());

        try {
            $data->export('');
            self::fail('An empty customer is refused.');
        } catch (InvalidPickup) {
            self::addToAssertionCount(1);
        }

        $this->expectException(InvalidPickup::class);

        $data->erase("customer\n");
    }

    /**
     * @return array{InMemoryPickups, InMemoryHandOverLog}
     */
    private function stores(): array
    {
        $pickups = new InMemoryPickups();
        $agreed = Fixture::point()->agreed();
        $pickups->save(Pickup::place('WEB-1', 'customer-7', $agreed, Fixture::slot('2026-11-24 14:00'), Fixture::at('2026-11-24 09:00'), 'Élise Tremblay'));
        $pickups->save(Pickup::place('WEB-2', 'customer-8', $agreed, Fixture::slot('2026-11-24 14:00'), Fixture::at('2026-11-24 09:00'), 'Alex'));
        $pickups->save(Pickup::place('WEB-3', 'customer-7', $agreed, Fixture::slot('2026-11-24 15:00'), Fixture::at('2026-11-24 09:00')));

        $log = new InMemoryHandOverLog();
        $log->record(new HandOver('WEB-0', 'customer-7', 'store-main', 'counter-1', 'staff-3', Fixture::at('2026-11-20 14:05'), 'Sam', 'Sam Roy'));
        $log->record(new HandOver('WEB-9', 'customer-8', 'store-main', 'counter-1', 'staff-3', Fixture::at('2026-11-20 14:05'), 'Alex'));

        return [$pickups, $log];
    }
}
