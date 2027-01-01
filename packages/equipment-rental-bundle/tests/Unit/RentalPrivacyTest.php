<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Tests\Unit;

use Phil\EquipmentRental\CountedPiece;
use Phil\EquipmentRental\Evidence;
use Phil\EquipmentRental\PickedPiece;
use Phil\EquipmentRental\PieceCondition;
use Phil\EquipmentRental\Selection;
use Phil\EquipmentRentalBundle\Application\Contract\RentalDirectory;
use Phil\EquipmentRentalBundle\Application\HolderErasure;
use Phil\EquipmentRentalBundle\Integration\Privacy\RentalPrivacy;
use Phil\EquipmentRentalBundle\Tests\Fixture\RentalWorld;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\StockroomBundle\Infrastructure\Dbal\StockroomTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RentalPrivacy::class)]
#[CoversClass(HolderErasure::class)]
final class RentalPrivacyTest extends TestCase
{
    public function testARentalIsExportedThenForgottenOnceSettled(): void
    {
        $world = RentalWorld::sqlite();
        $stock = new StockroomTables('phil_rental_test_stock_');
        $privacy = new RentalPrivacy($world->directory, $world->erasure, $world->tables, $stock);
        $rental = $world->desk->book(Selection::of('camera', 2), $world->span('2027-01-04 09:00', '2027-01-05 17:00'), 'card-1', 'order-7')->id;
        $world->desk->book(Selection::of('camera'), $world->span('2027-01-06 09:00', '2027-01-06 17:00'), 'card-2');
        $world->deposits->record($rental, 'envelope 12');
        $world->counter->handOver($rental);
        $world->counter->takeBack($rental, [new CountedPiece($world->cameras), new CountedPiece($world->cameras, 1, PieceCondition::Damaged, new Evidence('Scratched by Ann.', ['photo-1']))]);

        $person = DataSubject::fromString('card-1');

        $exported = $privacy->export($person)['rentals'] ?? null;
        self::assertIsArray($exported);
        self::assertCount(1, $exported);
        self::assertIsArray($exported[0]);
        self::assertSame([$rental, 'order-7', ['amount' => '40.00', 'currency' => 'CAD']], [$exported[0]['rental'], $exported[0]['reference'], $exported[0]['deposit']]);
        self::assertStringContainsString('Scratched by Ann.', json_encode($exported, \JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('envelope 12', json_encode($exported, \JSON_THROW_ON_ERROR));

        $waiting = $privacy->erase($person);
        self::assertSame(ErasureEffect::Survives, $waiting->effects[$world->tables->rentals.'.holder']);
        self::assertSame('card-1', $world->rentals->get($rental)?->holder, 'the deposit is still to settle');

        $world->deposits->settle($rental);
        self::assertSame(1, $world->erasure->eraseWaiting());
        self::assertSame([], $privacy->export($person));
        self::assertSame([], $privacy->export(DataSubject::fromString(HolderErasure::ERASED)));
        self::assertStringNotContainsString('Ann', serialize($world->rentals->get($rental)));
        self::assertCount(1, $world->directory->ofHolder('card-2', 10));

        $done = $privacy->erase($person)->effects;
        self::assertSame([
            'phil_rental_test_rental.holder' => ErasureEffect::Redacted,
            'phil_rental_test_rental.reference' => ErasureEffect::Redacted,
            'phil_rental_test_rental.deposit_reference' => ErasureEffect::Redacted,
            'phil_rental_test_handed_piece.note' => ErasureEffect::Redacted,
            'phil_rental_test_handed_piece.photos' => ErasureEffect::Redacted,
            'phil_rental_test_returned_piece.note' => ErasureEffect::Redacted,
            'phil_rental_test_returned_piece.photos' => ErasureEffect::Redacted,
            'phil_rental_test_stock_movement.note' => ErasureEffect::Survives,
        ], $done, 'the journal of the stockroom keeps its notes');
    }

    public function testAllThatARentalSaysOfItsPersonIsExported(): void
    {
        $world = RentalWorld::sqlite();
        $rental = $world->desk->book(Selection::of('camera', 2), $world->span('2027-01-04 09:00', '2027-01-05 09:00'), 'card-1')->id;
        $export = $this->privacy($world)->export(DataSubject::fromString('card-1'));
        self::assertIsArray($export['rentals'] ?? null);
        self::assertIsArray($export['rentals'][0]);
        self::assertSame([null, null, null, null], [$export['rentals'][0]['handed_over_at'], $export['rentals'][0]['closed_at'], $export['rentals'][0]['late_fee'], $export['rentals'][0]['due']]);

        $world->deposits->record($rental, 'envelope 12');
        $world->counter->handOver($rental, [new PickedPiece($world->cameras, 2, new Evidence('Lent with a bag.', ['photo-1']))]);
        $world->clock->sleep(86_400 + 3600);
        $world->counter->takeBack($rental, [new CountedPiece($world->cameras), new CountedPiece($world->cameras, 1, PieceCondition::Damaged, new Evidence('Scratched.', ['photo-2']))]);
        $world->deposits->settle($rental, Money::of(700, Currency::of('CAD')));

        self::assertSame(['rentals' => [[
            'rental' => $rental,
            'status' => 'returned',
            'starts_at' => '2027-01-04T09:00:00-05:00',
            'ends_at' => '2027-01-05T09:00:00-05:00',
            'created_at' => '2027-01-04T14:00:00+00:00',
            'handed_over_at' => '2027-01-04T14:00:00+00:00',
            'closed_at' => '2027-01-05T15:00:00+00:00',
            'reference' => null,
            'equipments' => [['equipment' => 'camera', 'quantity' => 2]],
            'handed_over' => [['equipment' => 'camera', 'item' => $world->cameras, 'quantity' => 2, 'note' => 'Lent with a bag.', 'photos' => ['photo-1']]],
            'returned' => [
                ['equipment' => 'camera', 'item' => $world->cameras, 'quantity' => 1, 'note' => null, 'photos' => [], 'condition' => 'good', 'returned_at' => '2027-01-05T15:00:00+00:00'],
                ['equipment' => 'camera', 'item' => $world->cameras, 'quantity' => 1, 'note' => 'Scratched.', 'photos' => ['photo-2'], 'condition' => 'damaged', 'returned_at' => '2027-01-05T15:00:00+00:00'],
            ],
            'deposit' => ['amount' => '40.00', 'currency' => 'CAD'],
            'late_fee' => ['amount' => '10.00', 'currency' => 'CAD'],
            'damages' => ['amount' => '7.00', 'currency' => 'CAD'],
            'charged' => ['amount' => '17.00', 'currency' => 'CAD'],
            'due' => ['amount' => '0.00', 'currency' => 'CAD'],
        ]]], $this->privacy($world)->export(DataSubject::fromString('card-1')));
    }

    public function testMoreRentalsThanOneQueryReadsAreExported(): void
    {
        $world = RentalWorld::sqlite();
        $rental = $world->desk->book(Selection::of('camera'), $world->span('2027-01-04 09:00', '2027-01-05 09:00'), 'card-1');
        $directory = self::createStub(RentalDirectory::class);
        $directory->method('ofHolder')->willReturnCallback(static fn (string $holder, int $limit, int $offset): array => \array_slice(array_fill(0, 501, $rental), $offset, $limit));

        $export = new RentalPrivacy($directory, $world->erasure, $world->tables, new StockroomTables())->export(DataSubject::fromString('card-1'));
        self::assertIsArray($export['rentals'] ?? null);
        self::assertCount(501, $export['rentals']);
    }

    private function privacy(RentalWorld $world): RentalPrivacy
    {
        return new RentalPrivacy($world->directory, $world->erasure, $world->tables, new StockroomTables('phil_rental_test_stock_'));
    }
}
