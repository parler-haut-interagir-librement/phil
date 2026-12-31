<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Tests\Unit;

use Closure;
use Phil\EquipmentRental\Accessory;
use Phil\EquipmentRental\CountedPiece;
use Phil\EquipmentRental\Equipment;
use Phil\EquipmentRental\EquipmentCatalog;
use Phil\EquipmentRental\Exception\UnknownRental;
use Phil\EquipmentRental\Field;
use Phil\EquipmentRental\Kit;
use Phil\EquipmentRental\PieceCondition;
use Phil\EquipmentRental\RentalLine;
use Phil\EquipmentRental\Tests\Unit\Fixture\Counter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Kit::class)]
#[CoversClass(Accessory::class)]
#[CoversClass(Field::class)]
#[CoversClass(Equipment::class)]
#[CoversClass(EquipmentCatalog::class)]
#[CoversClass(UnknownRental::class)]
final class EquipmentCatalogTest extends TestCase
{
    public function testAnEquipmentIsMadeOfItemsTheStockroomHas(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        try {
            $shop->catalog->save(new Equipment('chairs', 'Chair', ['chairs', 'unknown']));
            self::fail('An item the stockroom does not have was offered.');
        } catch (UnknownRental $unknownRental) {
            self::assertSame('The stockroom has no item with this identifier.', $unknownRental->getMessage());
        }

        self::assertSame(['chairs'], $shop->catalog->equipment('chairs')->items);
    }

    public function testAnItemIsOfferedByOneEquipment(): void
    {
        $shop = new Counter();
        $shop->pieces('1042', 4);
        $shop->pieces('1043', 4);

        self::assertSame(
            'The item "1042" belongs to another equipment: a piece is offered once.',
            Counter::invalid(static fn () => $shop->catalog->save(new Equipment('1043', 'Other', ['1043', '1042']))),
        );
        self::assertSame(['1043'], $shop->catalog->equipment('1043')->items);

        // Its own items are not another's.
        $shop->catalog->save(new Equipment('1042', 'Renamed', ['1042']));
        self::assertSame('Renamed', $shop->catalog->equipment('1042')->name);
    }

    public function testSavingReplacesThePiecesSetAsideAsWell(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);
        $shop->catalog->setAside('chairs', 2);
        $shop->catalog->save(new Equipment('chairs', 'Chair', ['chairs'], setAside: 1));

        self::assertSame(1, $shop->catalog->equipment('chairs')->setAside);
    }

    public function testAChangeStartsFromTheEquipmentAsItIsOnceLocked(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 10);
        $shop->pieces('tables', 2);

        $rental = $shop->out('chairs', 1, Counter::march('10:00', '14:00'));
        $renamed = static fn (Equipment $current): Equipment => new Equipment($current->id, 'Folding chair', $current->items, setAside: $current->setAside);
        $shop->rentals->before = static function () use ($shop, $rental): void {
            $shop->counter->takeBack($rental->id, [new CountedPiece('chairs', 1, PieceCondition::Damaged)]);
        };

        $changed = $shop->catalog->change('chairs', $renamed);
        self::assertSame(['Folding chair', 1], [$changed->name, $changed->setAside]);
        self::assertEquals($changed, $shop->catalog->equipment('chairs'));
        self::assertSame('An equipment keeps its identifier.', Counter::invalid(static fn (): Equipment => $shop->catalog->change('chairs', static fn (): Equipment => new Equipment('stools', 'Stool', ['chairs']))));
        self::assertSame('The item "tables" belongs to another equipment: a piece is offered once.', Counter::invalid(static fn (): Equipment => $shop->catalog->change('chairs', static fn (): Equipment => new Equipment('chairs', 'Chair', ['tables']))));
        self::assertEquals($changed, $shop->catalog->equipment('chairs'));
    }

    public function testPiecesAreSetAsideAndOfferedAgainOnceRepaired(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 10);

        $span = Counter::march('12:00', '14:00');

        self::assertSame(3, $shop->catalog->setAside('chairs', 3)->setAside);
        self::assertSame(7, $shop->availability->free('chairs', $span));
        self::assertSame(2, $shop->catalog->repaired('chairs')->setAside);
        self::assertSame(8, $shop->availability->free('chairs', $span));
        self::assertSame('A quantity is from 1 to 1000000, not -1.', Counter::invalid(static fn (): Equipment => $shop->catalog->repaired('chairs', 3)));
        self::assertSame('A quantity is from 1 to 1000000, not 0.', Counter::invalid(static fn (): Equipment => $shop->catalog->repaired('chairs', 0)));
        self::assertSame(0, $shop->catalog->repaired('chairs', 2)->setAside);
        self::assertSame(['chairs'], $shop->rentals->locks[\count($shop->rentals->locks) - 1]);
    }

    public function testAKitIsMadeOfEquipmentsOffered(): void
    {
        $shop = new Counter();
        $shop->pieces('speakers', 4);

        $kit = new Kit('sound', 'Sound', [new RentalLine('speakers', 2)]);
        $shop->catalog->saveKit($kit);

        self::assertSame($kit, $shop->catalog->kit('sound'));

        $this->expectExceptionObject(UnknownRental::equipment());
        $shop->catalog->saveKit(new Kit('sound', 'Sound', [new RentalLine('speakers'), new RentalLine('cables')]));
    }

    public function testTheAccessoriesOfAResourceReplaceThoseItHad(): void
    {
        $shop = new Counter();
        $shop->pieces('projectors', 1);
        $shop->pieces('microphones', 4);

        $accessories = [new Accessory('projectors'), new Accessory('microphones', 2, false)];

        $shop->catalog->attach('room-1', $accessories);
        self::assertSame($accessories, $shop->catalog->accessoriesOf('room-1'));
        self::assertSame([], $shop->catalog->accessoriesOf('room-2'));

        $shop->catalog->attach('room-1', []);
        self::assertSame([], $shop->catalog->accessoriesOf('room-1'));
    }

    public function testAResourceHasAtMost100AccessoriesEachOnce(): void
    {
        $shop = new Counter();
        $accessories = [];

        for ($number = 1; $number <= 101; ++$number) {
            $shop->pieces('piece-'.$number, 1);
            $accessories[] = new Accessory('piece-'.$number);
        }

        $message = 'A resource has at most 100 accessories, each equipment once.';
        self::assertSame($message, Counter::invalid(static fn () => $shop->catalog->attach('room-1', $accessories)));
        self::assertSame($message, Counter::invalid(static fn () => $shop->catalog->attach('room-1', [$accessories[0], new Accessory('piece-1', 2)])));
        self::assertStringStartsWith('The identifier of a resource is', Counter::invalid(static fn () => $shop->catalog->attach('room 1', [])));

        $shop->catalog->attach('room-1', \array_slice($accessories, 0, 100));
        self::assertCount(100, $shop->catalog->accessoriesOf('room-1'));
    }

    /**
     * @return iterable<string, array{Closure(EquipmentCatalog): mixed, UnknownRental}>
     */
    public static function unknown(): iterable
    {
        yield 'an equipment' => [static fn (EquipmentCatalog $catalog): mixed => $catalog->equipment('nothing'), UnknownRental::equipment()];
        yield 'an equipment changed' => [static fn (EquipmentCatalog $catalog): mixed => $catalog->change('nothing', static fn (Equipment $current): Equipment => $current), UnknownRental::equipment()];
        yield 'pieces set aside' => [static fn (EquipmentCatalog $catalog): mixed => $catalog->setAside('nothing', 1), UnknownRental::equipment()];
        yield 'pieces repaired' => [static fn (EquipmentCatalog $catalog): mixed => $catalog->repaired('nothing'), UnknownRental::equipment()];
        yield 'a kit' => [static fn (EquipmentCatalog $catalog): mixed => $catalog->kit('nothing'), UnknownRental::kit()];
        yield 'an accessory' => [static fn (EquipmentCatalog $catalog) => $catalog->attach('room-1', [new Accessory('nothing')]), UnknownRental::equipment()];
    }

    /**
     * @param Closure(EquipmentCatalog): mixed $request
     */
    #[DataProvider('unknown')]
    public function testWhatDoesNotExistIsNamedWithoutItsIdentifier(Closure $request, UnknownRental $unknown): void
    {
        self::assertStringNotContainsString('nothing', $unknown->getMessage());
        $this->expectExceptionObject($unknown);
        $request(new Counter()->catalog);
    }
}
