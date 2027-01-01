<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Tests\Unit;

use Phil\EquipmentRental\Accessory;
use Phil\EquipmentRental\Equipment;
use Phil\EquipmentRental\HandedPiece;
use Phil\EquipmentRental\Kit;
use Phil\EquipmentRental\Memory\InMemoryAccessories;
use Phil\EquipmentRental\Memory\InMemoryEquipments;
use Phil\EquipmentRental\Memory\InMemoryKits;
use Phil\EquipmentRental\Memory\InMemoryRentals;
use Phil\EquipmentRental\PieceCondition;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalLine;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\RentedLine;
use Phil\EquipmentRental\ReturnedPiece;
use Phil\EquipmentRental\Tests\Unit\Fixture\Counter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryAccessories::class)]
#[CoversClass(InMemoryEquipments::class)]
#[CoversClass(InMemoryKits::class)]
#[CoversClass(InMemoryRentals::class)]
final class MemoryTest extends TestCase
{
    public function testTheEquipmentsAreFoundByTheirItems(): void
    {
        $store = new InMemoryEquipments();
        $chairs = new Equipment('7', 'Chair', ['1042', '1043']);
        $store->save($chairs);

        self::assertSame($chairs, $store->get('7'));
        self::assertSame($chairs, $store->ofItem('1043'));
        self::assertNull($store->ofItem('01043'));
        self::assertNull($store->get('07'));

        $store->reset();
        self::assertNull($store->get('7'));
    }

    public function testTheKitsAndTheAccessoriesAreKeptUntilTheReset(): void
    {
        $kits = new InMemoryKits();
        $kit = new Kit('sound', 'Sound', [new RentalLine('speakers')]);
        $kits->save($kit);
        self::assertSame($kit, $kits->get('sound'));
        $kits->reset();
        self::assertNull($kits->get('sound'));

        $accessories = new InMemoryAccessories();
        $accessory = new Accessory('projectors');
        $accessories->save('room-1', [$accessory]);
        self::assertSame([$accessory], $accessories->of('room-1'));
        $accessories->reset();
        self::assertSame([], $accessories->of('room-1'));
    }

    /**
     * @return iterable<string, array{Rental, string, string, bool}>
     */
    public static function occupying(): iterable
    {
        $span = Counter::march('12:00', '14:00');
        $out = static fn (string $from): Rental => Counter::written($span)->handOver([new HandedPiece('chairs', 'chair', 2)], Counter::at('2027-03-01 '.$from));
        $returned = $out('11:00')->takeBack([new ReturnedPiece('chairs', 'chair', 2, PieceCondition::Good, Counter::at('2027-03-01 15:00'))], Counter::at('2027-03-01 15:00'));

        yield 'confirmed, over its span' => [Counter::written($span), '13:59', '16:00', true];
        yield 'confirmed, after its span' => [Counter::written($span), '14:00', '16:00', false];
        yield 'confirmed, before its span' => [Counter::written($span), '10:00', '12:00', false];
        yield 'held' => [Counter::written($span, RentalStatus::Held), '13:00', '16:00', true];
        yield 'cancelled' => [Counter::written($span, RentalStatus::Cancelled), '13:00', '16:00', false];
        yield 'expired' => [Counter::written($span, RentalStatus::Expired), '13:00', '16:00', false];
        yield 'out, whatever the dates' => [$out('12:00'), '20:00', '21:00', true];
        yield 'returned, before its start but after it left' => [$returned, '11:30', '11:45', true];
        yield 'returned, before it left' => [$returned, '10:00', '11:00', false];
        yield 'returned late, after its end' => [$returned, '14:30', '16:00', true];
        yield 'returned late, after its return' => [$returned, '15:00', '16:00', false];
        yield 'of another equipment' => [Counter::written($span, lines: [new RentedLine('tables', 1)]), '13:00', '16:00', false];
    }

    #[DataProvider('occupying')]
    public function testTheRentalsToCountForASpan(Rental $rental, string $from, string $until, bool $counted): void
    {
        $store = new InMemoryRentals();
        $store->save($rental);

        self::assertSame($counted ? [$rental] : [], $store->occupying('chairs', Counter::march($from, $until)));
    }

    public function testTheRentalsAreListedInTheirOrder(): void
    {
        $store = new InMemoryRentals();
        $span = Counter::march('12:00', '14:00');
        $later = Counter::march('13:00', '15:00');

        foreach (['b' => $span, 'c' => $later, 'a' => $span] as $id => $interval) {
            $store->save(Counter::written($interval, id: $id));
        }

        $ids = static fn (Rental $rental): string => $rental->id;
        self::assertSame(['a', 'b', 'c'], array_map($ids, $store->starting(Counter::march('12:00', '18:00'), 10)));
        self::assertSame(['a', 'b'], array_map($ids, $store->starting(Counter::march('12:00', '13:00'), 10)));
        self::assertSame(['c'], array_map($ids, $store->starting(Counter::march('12:01', '18:00'), 10)));
        self::assertSame([], $store->starting(Counter::march('12:00', '18:00'), -1));

        $store->remove('a');
        self::assertNull($store->get('a'));
        self::assertSame('done', $store->exclusively(['chairs'], static fn (): string => 'done'));

        $store->reset();
        self::assertNull($store->get('b'));
    }
}
