<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Tests\Unit;

use Closure;
use Phil\EquipmentRental\Accessory;
use Phil\EquipmentRental\CountedPiece;
use Phil\EquipmentRental\Equipment;
use Phil\EquipmentRental\Evidence;
use Phil\EquipmentRental\Exception\RentalRefused;
use Phil\EquipmentRental\Field;
use Phil\EquipmentRental\HandedPiece;
use Phil\EquipmentRental\Kit;
use Phil\EquipmentRental\LateFee;
use Phil\EquipmentRental\PickedPiece;
use Phil\EquipmentRental\PieceCondition;
use Phil\EquipmentRental\PreparationLine;
use Phil\EquipmentRental\QuantityAnswer;
use Phil\EquipmentRental\RentalDecision;
use Phil\EquipmentRental\RentalLine;
use Phil\EquipmentRental\RentalRefusal;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\RentedLine;
use Phil\EquipmentRental\ReturnedPiece;
use Phil\EquipmentRental\Selection;
use Phil\EquipmentRental\Settlement;
use Phil\EquipmentRental\Tests\Unit\Fixture\Counter;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\Reservation\Violation;
use Phil\Reservation\ViolationCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Accessory::class)]
#[CoversClass(CountedPiece::class)]
#[CoversClass(Equipment::class)]
#[CoversClass(Evidence::class)]
#[CoversClass(Field::class)]
#[CoversClass(HandedPiece::class)]
#[CoversClass(Kit::class)]
#[CoversClass(PickedPiece::class)]
#[CoversClass(PreparationLine::class)]
#[CoversClass(QuantityAnswer::class)]
#[CoversClass(RentalDecision::class)]
#[CoversClass(RentalLine::class)]
#[CoversClass(RentalRefused::class)]
#[CoversClass(RentalStatus::class)]
#[CoversClass(RentedLine::class)]
#[CoversClass(ReturnedPiece::class)]
#[CoversClass(Selection::class)]
#[CoversClass(Settlement::class)]
final class ValuesTest extends TestCase
{
    private const string PIECES = 'A quantity is from 1 to 1000000, not ';

    public function testAnEquipmentTakesItsBounds(): void
    {
        $items = array_map(static fn (int $number): string => 'item-'.$number, range(1, 500));
        $equipment = new Equipment('chairs', '  Folding chair ', [...$items, 'item-1'], 43_200, 43_200, 1_000_000, Counter::cad(1), new LateFee(Counter::cad(1)));

        self::assertSame('Folding chair', $equipment->name);
        self::assertSame($items, $equipment->items);
        self::assertSame([43_200, 43_200, 1_000_000], [$equipment->preparationMinutes, $equipment->turnaroundMinutes, $equipment->setAside]);
    }

    public function testItemsMadeOfDigitsStayApart(): void
    {
        self::assertSame(['1', '01', '1.0'], new Equipment('7', 'Seven', ['1', '01', '1.0', '1'])->items);
    }

    public function testSettingPiecesAsideKeepsTheRest(): void
    {
        $fee = new LateFee(Counter::cad(100));
        $equipment = new Equipment('chairs', 'Chair', ['a', 'b'], 10, 20, 1, Counter::cad(500), $fee);

        self::assertEquals(new Equipment('chairs', 'Chair', ['a', 'b'], 10, 20, 3, Counter::cad(500), $fee), $equipment->withSetAside(3));
        self::assertSame(0, $equipment->withSetAside(0)->setAside);
    }

    /**
     * @return iterable<string, array{Closure(): mixed, string}>
     */
    public static function refusedValues(): iterable
    {
        $minutes = 'A preparation and a turnaround last from 0 to 43200 minutes.';
        $items = 'An equipment is made of 1 to 500 items.';
        $usd = Money::of(100, Currency::of('USD'));

        yield 'an equipment without items' => [static fn (): Equipment => new Equipment('a', 'A', []), $items];
        yield 'an equipment of 501 items' => [static fn (): Equipment => new Equipment('a', 'A', array_map(static fn (int $number): string => 'i'.$number, range(1, 501))), $items];
        yield 'an equipment without a name' => [static fn (): Equipment => new Equipment('a', ' ', ['i']), 'The name of an equipment is a text of 1 to 200 characters, without control characters.'];
        yield 'a negative preparation' => [static fn (): Equipment => new Equipment('a', 'A', ['i'], preparationMinutes: -1), $minutes];
        yield 'a preparation above 30 days' => [static fn (): Equipment => new Equipment('a', 'A', ['i'], preparationMinutes: 43_201), $minutes];
        yield 'a negative turnaround' => [static fn (): Equipment => new Equipment('a', 'A', ['i'], turnaroundMinutes: -1), $minutes];
        yield 'a turnaround above 30 days' => [static fn (): Equipment => new Equipment('a', 'A', ['i'], turnaroundMinutes: 43_201), $minutes];
        yield 'fewer than no pieces aside' => [static fn (): Equipment => new Equipment('a', 'A', ['i'], setAside: -1), self::PIECES.'-1.'];
        yield 'too many pieces aside' => [static fn (): Equipment => new Equipment('a', 'A', ['i'], setAside: 1_000_001), self::PIECES.'1000001.'];
        yield 'a deposit of zero' => [static fn (): Equipment => new Equipment('a', 'A', ['i'], deposit: Counter::cad(0)), 'A deposit is above zero; without one, it is null.'];
        yield 'a negative deposit' => [static fn (): Equipment => new Equipment('a', 'A', ['i'], deposit: Counter::cad(-1)), 'A deposit is above zero; without one, it is null.'];
        yield 'terms in two currencies' => [static fn (): Equipment => new Equipment('a', 'A', ['i'], deposit: Counter::cad(1), lateFee: new LateFee($usd)), 'The deposit and the late fee of an equipment are in the same currency.'];
        yield 'an empty kit' => [static fn (): Kit => new Kit('a', 'A', []), 'A rental has at least one equipment.'];
        yield 'a kit without a name' => [static fn (): Kit => new Kit('a', '', [new RentalLine('b')]), 'The name of a kit is a text of 1 to 200 characters, without control characters.'];
        yield 'no copy of a kit' => [static fn (): array => new Kit('a', 'A', [new RentalLine('b')])->lines(0), self::PIECES.'0.'];
        yield 'too many pieces of a kit' => [static fn (): array => new Kit('a', 'A', [new RentalLine('b', 2)])->lines(500_001), self::PIECES.'1000002.'];
        yield 'a line of nothing' => [static fn (): RentalLine => new RentalLine('a', 0), self::PIECES.'0.'];
        yield 'an accessory of nothing' => [static fn (): Accessory => new Accessory('a', 0), self::PIECES.'0.'];
        yield 'a rented line of nothing' => [static fn (): RentedLine => new RentedLine('a', 0), self::PIECES.'0.'];
        yield 'nothing picked' => [static fn (): PickedPiece => new PickedPiece('a', 0), self::PIECES.'0.'];
        yield 'nothing counted' => [static fn (): CountedPiece => new CountedPiece('a', 0), self::PIECES.'0.'];
        yield 'nothing handed over' => [static fn (): HandedPiece => new HandedPiece('a', 'b', 0), self::PIECES.'0.'];
        yield 'nothing returned' => [static fn (): ReturnedPiece => new ReturnedPiece('a', 'b', 0, PieceCondition::Good, Counter::at(Counter::NOW)), self::PIECES.'0.'];
        yield 'an empty selection' => [static fn (): Selection => new Selection([]), 'A rental has at least one equipment.'];
        yield 'lines added up above the bound' => [static fn (): Selection => new Selection([new RentalLine('a', 1_000_000), new RentalLine('a')]), self::PIECES.'1000001.'];
        yield '101 equipments' => [static fn (): Selection => new Selection(self::lines(101)), 'A rental has at most 100 equipments.'];
        yield '21 photos' => [static fn (): Evidence => new Evidence(photos: array_map(static fn (int $number): string => 'photo-'.$number, range(1, 21))), 'A piece has at most 20 photos each time.'];
        yield 'an empty note' => [static fn (): Evidence => new Evidence(''), 'The note on a piece is a text of 1 to 1000 characters, without control characters.'];
        yield 'a note too long' => [static fn (): Evidence => new Evidence(str_repeat('é', 1001)), 'The note on a piece is a text of 1 to 1000 characters, without control characters.'];
        yield 'a settlement in two currencies' => [static fn (): Settlement => new Settlement(Counter::cad(1), Counter::cad(1), $usd), 'The amounts of a settlement are not negative and are in one currency.'];
        yield 'a negative late fee settled' => [static fn (): Settlement => new Settlement(Counter::cad(1), Counter::cad(-1), Counter::cad(0)), 'The amounts of a settlement are not negative and are in one currency.'];
        yield 'negative damages' => [static fn (): Settlement => new Settlement(Counter::cad(1), Counter::cad(0), Counter::cad(-1)), 'The amounts of a settlement are not negative and are in one currency.'];
    }

    /**
     * @param Closure(): mixed $value
     */
    #[DataProvider('refusedValues')]
    public function testAValueOutOfBoundsIsRefused(Closure $value, string $message): void
    {
        self::assertSame($message, Counter::invalid($value));
    }

    /**
     * @return iterable<string, array{Closure(string): mixed, string}>
     */
    public static function identifiers(): iterable
    {
        $moment = Counter::at(Counter::NOW);

        yield 'an equipment' => [static fn (string $id): Equipment => new Equipment($id, 'A', ['i']), 'identifier of an equipment'];
        yield 'an item' => [static fn (string $id): Equipment => new Equipment('a', 'A', ['i', $id]), 'item of an equipment'];
        yield 'a kit' => [static fn (string $id): Kit => new Kit($id, 'A', [new RentalLine('b')]), 'identifier of a kit'];
        yield 'a line' => [static fn (string $id): RentalLine => new RentalLine($id), 'equipment of a line'];
        yield 'an accessory' => [static fn (string $id): Accessory => new Accessory($id), 'equipment of a line'];
        yield 'a rented line' => [static fn (string $id): RentedLine => new RentedLine($id, 1), 'equipment of a line'];
        yield 'an item picked' => [static fn (string $id): PickedPiece => new PickedPiece($id), 'item picked'];
        yield 'an item counted' => [static fn (string $id): CountedPiece => new CountedPiece($id), 'item counted'];
        yield 'an equipment handed over' => [static fn (string $id): HandedPiece => new HandedPiece($id, 'i', 1), 'equipment handed over'];
        yield 'an item handed over' => [static fn (string $id): HandedPiece => new HandedPiece('a', $id, 1), 'item handed over'];
        yield 'an equipment returned' => [static fn (string $id): ReturnedPiece => new ReturnedPiece($id, 'i', 1, PieceCondition::Good, $moment), 'equipment returned'];
        yield 'an item returned' => [static fn (string $id): ReturnedPiece => new ReturnedPiece('a', $id, 1, PieceCondition::Good, $moment), 'item returned'];
        yield 'a photo' => [static fn (string $id): Evidence => new Evidence(photos: [$id]), 'photo of a piece'];
    }

    /**
     * @param Closure(string): mixed $value
     */
    #[DataProvider('identifiers')]
    public function testAnEMailAddressIsNeverAnIdentifierNorRepeated(Closure $value, string $what): void
    {
        $message = Counter::invalid(static fn (): mixed => $value('someone@example.org'));

        self::assertSame(\sprintf('The %s is 1 to 128 letters, digits, dots, underscores, colons or hyphens, never an e-mail address.', $what), $message);
    }

    public function testASelectionAddsUpTheLinesOfAnEquipment(): void
    {
        $selection = new Selection([new RentalLine('7', 2), new RentalLine('chairs'), new RentalLine('7', 3)]);

        self::assertEquals([new RentalLine('7', 5), new RentalLine('chairs')], $selection->lines);
        self::assertEquals([new RentalLine('7', 6), new RentalLine('chairs'), new RentalLine('tables', 4)], $selection->with(new Selection([new RentalLine('tables', 4), new RentalLine('7')]))->lines);
        self::assertCount(100, new Selection(self::lines(100))->lines);
    }

    public function testTheEquipmentsOfASelectionAreLockedInOneOrder(): void
    {
        $selection = new Selection([new RentalLine('9a'), new RentalLine('10'), new RentalLine('1e1')]);

        self::assertSame(['10', '1e1', '9a'], $selection->equipments());
    }

    public function testTwoSelectionsAreTheSameWhateverTheirOrder(): void
    {
        $selection = new Selection([new RentalLine('10', 2), new RentalLine('9a'), new RentalLine('1e1')]);

        self::assertTrue($selection->equals(new Selection([new RentalLine('1e1'), new RentalLine('10', 2), new RentalLine('9a')])));
        self::assertFalse($selection->equals(new Selection([new RentalLine('1e1'), new RentalLine('10', 3), new RentalLine('9a')])));
        self::assertFalse($selection->equals(new Selection([new RentalLine('10', 2), new RentalLine('9a')])));
    }

    public function testAKitGivesThePartsOfItsCopies(): void
    {
        $kit = new Kit('sound', ' Sound system ', [new RentalLine('speakers', 2), new RentalLine('cables', 4)]);

        self::assertSame('Sound system', $kit->name);
        self::assertEquals([new RentalLine('speakers', 6), new RentalLine('cables', 12)], Selection::ofKit($kit, 3)->lines);
        self::assertEquals($kit->parts->lines, Selection::ofKit($kit)->lines);
    }

    public function testEvidenceIsANoteAndTwentyPhotos(): void
    {
        $photos = array_map(static fn (int $number): string => 'photo-'.$number, range(1, 20));
        $evidence = new Evidence("  Scratch on the lid.\n", $photos);

        self::assertSame('Scratch on the lid.', $evidence->note);
        self::assertSame($photos, $evidence->photos);
        self::assertNull(new Evidence()->note);
    }

    /**
     * @return iterable<string, array{int, int, int, array{int, int, int}}>
     */
    public static function settlements(): iterable
    {
        yield 'nothing to pay' => [20_000, 0, 0, [0, 0, 20_000]];
        yield 'a part of the deposit' => [20_000, 5_000, 4_000, [9_000, 0, 11_000]];
        yield 'the whole deposit' => [20_000, 15_000, 5_000, [20_000, 0, 0]];
        yield 'more than the deposit' => [20_000, 15_000, 5_001, [20_000, 1, 0]];
        yield 'no deposit' => [0, 2_500, 0, [0, 2_500, 0]];
    }

    /**
     * @param array{int, int, int} $expected charged, due, released
     */
    #[DataProvider('settlements')]
    public function testASettlementSharesWhatIsOwed(int $deposit, int $lateFee, int $damages, array $expected): void
    {
        $settlement = new Settlement(Counter::cad($deposit), Counter::cad($lateFee), Counter::cad($damages));

        self::assertSame($expected, [$settlement->charged->minorUnits, $settlement->due->minorUnits, $settlement->released->minorUnits]);
        self::assertFalse($settlement->collected);
        self::assertEquals(new Settlement(Counter::cad($deposit), Counter::cad($lateFee), Counter::cad($damages), true), $settlement->collected());
    }

    public function testADecisionGivesItsReasonsByEquipment(): void
    {
        $closed = new RentalRefusal(new Violation(ViolationCode::Unavailable));
        $full = new RentalRefusal(new Violation(ViolationCode::Full, ['free' => 1]), 'chairs');
        $decision = new RentalDecision([$closed, $full]);

        self::assertFalse($decision->allowed());
        self::assertTrue(new RentalDecision()->allowed());
        self::assertTrue($decision->has(ViolationCode::Full));
        self::assertFalse($decision->has(ViolationCode::Quantity));
        self::assertSame([$full], $decision->of('chairs'));
        self::assertSame([], $decision->of('tables'));
        self::assertSame($decision, new RentalRefused($decision)->decision);
    }

    public function testAnAnswerIsEnoughFromTheQuantityAskedFor(): void
    {
        self::assertFalse(new QuantityAnswer(3, 2, null)->isEnough());
        self::assertTrue(new QuantityAnswer(3, 3, null)->isEnough());
    }

    public function testAPreparationIsShortBelowItsQuantity(): void
    {
        self::assertTrue(new PreparationLine('chairs', 'Chair', 3, [], 2)->isShort());
        self::assertFalse(new PreparationLine('chairs', 'Chair', 3, [], 3)->isShort());
    }

    public function testOnlyAReturnACancellationOrAnExpiryClosesARental(): void
    {
        $closed = array_filter(RentalStatus::cases(), static fn (RentalStatus $status): bool => $status->isClosed());

        self::assertSame([RentalStatus::Returned, RentalStatus::Cancelled, RentalStatus::Expired], array_values($closed));
    }

    /**
     * @return list<RentalLine>
     */
    private static function lines(int $count): array
    {
        return array_map(static fn (int $number): RentalLine => new RentalLine('equipment-'.$number), range(1, $count));
    }
}
