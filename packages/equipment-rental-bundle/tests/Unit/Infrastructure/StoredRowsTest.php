<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Tests\Unit\Infrastructure;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\TransactionIsolationLevel;
use LogicException;
use Phil\EquipmentRental\Accessory;
use Phil\EquipmentRental\CountedPiece;
use Phil\EquipmentRental\Equipment;
use Phil\EquipmentRental\Evidence;
use Phil\EquipmentRental\HandedPiece;
use Phil\EquipmentRental\Kit;
use Phil\EquipmentRental\LateFee;
use Phil\EquipmentRental\PickedPiece;
use Phil\EquipmentRental\PieceCondition;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalLine;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\RentedLine;
use Phil\EquipmentRental\Selection;
use Phil\EquipmentRentalBundle\Application\HolderErasure;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalAccessories;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalEquipments;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalKits;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalRentalDirectory;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalRentals;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalRenterRecords;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\RentalReader;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\RentalTables;
use Phil\EquipmentRentalBundle\Tests\Fixture\RecordingLogger;
use Phil\EquipmentRentalBundle\Tests\Fixture\RentalWorld;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\Reservation\Interval;
use Phil\StockroomBundle\Infrastructure\Dbal\StockroomTables;
use Phil\StockroomBundle\Infrastructure\Dbal\StockroomTransactions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * What the rows hold, in which order they come back, and which statements write them.
 */
#[CoversClass(DbalEquipments::class)]
#[CoversClass(DbalKits::class)]
#[CoversClass(DbalAccessories::class)]
#[CoversClass(DbalRentals::class)]
#[CoversClass(DbalRentalDirectory::class)]
#[CoversClass(DbalRenterRecords::class)]
#[CoversClass(RentalReader::class)]
final class StoredRowsTest extends TestCase
{
    public function testListsComeBackWholeInTheirOrderAndAreReplacedAlone(): void
    {
        $world = RentalWorld::sqlite();
        $world->equipments->save(new Equipment('lamps', 'Lamp', ['lamp-b', 'lamp-a']));
        $world->equipments->save(new Equipment('stands', 'Stand', ['stand-a']));
        $world->equipments->save(new Equipment('lamps', 'Lamp', ['lamp-c', 'lamp-b']));
        self::assertSame(['lamp-c', 'lamp-b'], $world->equipments->get('lamps')?->items);
        self::assertSame(['stand-a'], $world->equipments->get('stands')?->items);

        $world->kits->save(new Kit('duo', 'Duo', [new RentalLine('stands', 2), new RentalLine('lamps', 3)]));
        $world->kits->save(new Kit('7', 'Seven', [new RentalLine('lamps')]));

        $duo = new Kit('duo', 'Duo', [new RentalLine('lamps', 4), new RentalLine('stands')]);
        $world->kits->save($duo);
        self::assertEquals([$duo, new Kit('7', 'Seven', [new RentalLine('lamps')])], $world->kits->page(10));

        $world->accessories->save('studio', [new Accessory('stands')]);
        $world->accessories->save('stage', [new Accessory('stands')]);
        $world->accessories->save('studio', [new Accessory('stands', 2), new Accessory('lamps', 1, false)]);
        self::assertEquals([new Accessory('stands', 2), new Accessory('lamps', 1, false)], $world->accessories->of('studio'));
        self::assertEquals([new Accessory('stands')], $world->accessories->of('stage'));
    }

    public function testAPageHasItsBounds(): void
    {
        $world = RentalWorld::sqlite();
        $world->equipments->save(new Equipment('lamps', 'A lamp', ['lamp']));
        $world->kits->save(new Kit('solo', 'Solo', [new RentalLine('lamps')]));
        $world->kits->save(new Kit('duo', 'Duo', [new RentalLine('lamps', 2)]));

        $equipments = static fn (int $limit, int $offset = 0): array => array_map(static fn (Equipment $equipment): string => $equipment->id, $world->equipments->page($limit, $offset));
        $kits = static fn (int $limit, int $offset = 0): array => array_map(static fn (Kit $kit): string => $kit->id, $world->kits->page($limit, $offset));

        self::assertSame([['lamps', 'camera'], ['lamps'], ['camera'], ['lamps'], []], [$equipments(10), $equipments(1), $equipments(1, 1), $equipments(1, -1), $equipments(0)]);
        self::assertSame([['duo', 'solo'], ['duo'], ['solo'], ['duo'], []], [$kits(10), $kits(1), $kits(1, 1), $kits(1, -1), $kits(0)]);
        self::assertCount(2, $world->equipments->page(10));
        self::assertCount(2, $world->kits->page(10));
    }

    public function testTheRentalsComeInTheOrderOfTheirDates(): void
    {
        $world = RentalWorld::sqlite();
        $rental = fn (string $id, RentalStatus $status, string $start, string $end, ?string $closed = null, string $created = '2027-01-01 09:00'): Rental => $this->rental($id, $status, $start, $end, $closed, $created);

        $world->rentals->save($rental('b', RentalStatus::Confirmed, '2027-01-05 09:00', '2027-01-08 09:00'));
        $world->rentals->save($rental('a', RentalStatus::Confirmed, '2027-01-06 09:00', '2027-01-09 09:00', created: '2027-01-02 09:00'));
        $world->rentals->save($rental('c', RentalStatus::Out, '2027-01-02 09:00', '2027-01-04 09:00'));
        $world->rentals->save($rental('d', RentalStatus::Out, '2027-01-02 09:00', '2027-01-03 09:00'));
        $world->rentals->save($rental('e', RentalStatus::Cancelled, '2027-01-02 09:00', '2027-01-03 09:00', '2027-01-02 09:00'));
        $world->rentals->save($rental('f', RentalStatus::Cancelled, '2027-01-02 09:00', '2027-01-03 09:00', '2027-01-01 09:00'));

        $ids = static fn (array $rentals): string => implode(' ', array_map(static fn (Rental $rental): string => $rental->id, $rentals));

        self::assertSame('b a', $ids($world->rentals->starting($world->span('2027-01-05 09:00', '2027-01-07 09:00'), 10)));
        self::assertSame('d c', $ids($world->rentals->overdue($world->clock->now()->modify('+1 day'), 10)));
        self::assertSame('f e', $ids($world->rentals->settledBefore($world->clock->now(), 10)));
        self::assertSame('b c d e f a', $ids($world->rentals->ofReference('order-1')));
        self::assertSame('a b c d', $ids($world->rentals->occupying('camera', $world->span('2027-01-01 09:00', '2027-02-01 09:00'))));
        self::assertSame('a b f e d c', $ids($world->directory->ofHolder('card-1', 10)));
        self::assertSame('a b', $ids($world->directory->withStatus(RentalStatus::Confirmed, 10)));
        self::assertSame('', $ids($world->directory->withStatus(RentalStatus::Confirmed, 0)).$ids($world->directory->withStatus(RentalStatus::Confirmed, -1)));
        self::assertSame('b', $ids($world->directory->withStatus(RentalStatus::Confirmed, 10, 1)));
        self::assertSame('a', $ids($world->directory->withStatus(RentalStatus::Confirmed, 1, -1)));

        // Returned, their deposit still to settle.
        $deposit = [new RentedLine('camera', 1, Money::of(100, Currency::of('CAD')))];
        $world->rentals->save($this->rental('g', RentalStatus::Returned, '2027-01-02 09:00', '2027-01-03 09:00', '2027-01-03 09:00', lines: $deposit, deposit: 'envelope'));
        $world->rentals->save($this->rental('h', RentalStatus::Returned, '2027-01-02 09:00', '2027-01-03 09:00', '2027-01-02 09:00', lines: $deposit, deposit: 'envelope'));
        self::assertSame('h g', $ids($world->directory->toSettle(10)));
    }

    public function testAHoldExpiresAtTheSecondWhateverItsMicroseconds(): void
    {
        $world = RentalWorld::sqlite();

        foreach (['a-now' => '2027-01-04 09:00:00.500000', 'next' => '2027-01-04 09:00:01.000000', 'z-before' => '2027-01-04 08:00:00.000000'] as $id => $expiry) {
            $rental = $this->rental($id, RentalStatus::Held, '2027-01-06 09:00', '2027-01-07 09:00');
            $world->rentals->save(new Rental($id, 'card-1', $rental->interval, $rental->lines, RentalStatus::Held, $rental->createdAt, $this->at($expiry)));
        }

        self::assertSame(['z-before', 'a-now'], array_map(static fn (Rental $rental): string => $rental->id, $world->rentals->expiredHolds($world->clock->now(), 10)));
    }

    public function testARentalOccupiesItsPiecesForAsLongAsItHasThem(): void
    {
        $world = RentalWorld::sqlite();
        [$start, $end] = [$this->at('2027-01-05 09:00')->getTimestamp(), $this->at('2027-01-06 09:00')->getTimestamp()];
        $occupied = static fn (string $id): array => $world->connection->fetchAllNumeric('SELECT occupies_from, occupies_until FROM '.$world->tables->lines.' WHERE rental = ?', [$id]);

        foreach ([RentalStatus::Held, RentalStatus::Confirmed, RentalStatus::Out, RentalStatus::Cancelled, RentalStatus::Expired] as $status) {
            $world->rentals->save($this->rental($status->value, $status, '2027-01-05 09:00', '2027-01-06 09:00'));
        }

        self::assertSame([[$start, $end]], $occupied('held'));
        self::assertSame([[$start, $end]], $occupied('confirmed'));
        self::assertSame([[0, \PHP_INT_MAX]], $occupied('out'));
        self::assertSame([[null, null]], $occupied('cancelled'));
        self::assertSame([[null, null]], $occupied('expired'));

        $rental = $this->rental('confirmed', RentalStatus::Confirmed, '2027-01-05 09:00', '2027-01-06 09:00');
        $world->rentals->save($rental->handOver([new HandedPiece('camera', $world->cameras, 1)], $this->at('2027-01-05 08:00')));
        self::assertSame([[0, \PHP_INT_MAX]], $occupied('confirmed'));
        self::assertSame([[$start, $end]], $occupied('held'), 'the other rentals keep theirs');

        $world->rentals->save(new Rental('early', 'card-1', $rental->interval, $rental->lines, RentalStatus::Returned, $rental->createdAt, handedOverAt: $this->at('2027-01-05 08:00'), closedAt: $this->at('2027-01-06 10:00')));
        self::assertSame([[$start - 3600, $end + 3600]], $occupied('early'));
    }

    public function testTheLinesAreWrittenAgainOnlyWhenTheyChange(): void
    {
        $queries = new RecordingLogger();
        $world = RentalWorld::sqlite($queries);
        $fee = new LateFee(Money::of(500, Currency::of('CAD')), 60, 15, Money::of(900, Currency::of('CAD')));
        $lines = [new RentedLine('camera', 1), new RentedLine('lamps', 2, Money::of(100, Currency::of('CAD')), $fee), new RentedLine('stands', 1)];
        $rental = $this->rental('a', RentalStatus::Confirmed, '2027-01-05 09:00', '2027-01-06 09:00', lines: $lines);
        $other = $this->rental('b', RentalStatus::Confirmed, '2027-01-05 09:00', '2027-01-06 09:00');
        $world->rentals->save($rental);
        $world->rentals->save($other);
        self::assertEquals($rental, $world->rentals->get('a'), 'the currency of the second line, whatever the others lack');
        $queries->statements();

        $world->rentals->save($rental);
        self::assertSame([], $queries->statements('DELETE', 'INSERT'));

        $changed = $this->rental('a', RentalStatus::Confirmed, '2027-01-05 09:00', '2027-01-06 09:00', lines: [new RentedLine('lamps', 3)]);
        $world->rentals->save($changed);
        self::assertCount(2, $queries->statements('DELETE', 'INSERT'));
        self::assertEquals([$changed, $other], [$world->rentals->get('a'), $world->rentals->get('b')]);

        $world->equipments->save(new Equipment('lamps', 'Lamp', ['lamp']));
        $queries->statements();
        $world->equipments->save(new Equipment('lamps', 'Lamps', ['lamp']));
        self::assertSame([], $queries->statements('DELETE', 'INSERT'), 'the items did not change');
    }

    public function testARentalIsRemovedWithItsRowsAndNoOther(): void
    {
        $world = RentalWorld::sqlite();
        $rows = static fn (): array => array_map(static fn (string $table): mixed => $world->connection->fetchOne('SELECT COUNT(*) FROM '.$table), [$world->tables->rentals, $world->tables->lines, $world->tables->handed, $world->tables->returned]);
        $first = $this->returned($world, 'card-1');
        $second = $this->returned($world, 'card-2');
        self::assertSame([2, 2, 4, 4], $rows());

        $world->rentals->remove($first);
        self::assertSame([1, 1, 2, 2], $rows());
        self::assertCount(2, $world->rentals->get($second)->returned ?? []);
    }

    public function testOnlyTheRentalsOfThePersonAreForgotten(): void
    {
        $queries = new RecordingLogger();
        $world = RentalWorld::sqlite($queries);
        [$first, $second, $other] = [$this->returned($world, 'card-1'), $this->returned($world, 'card-1'), $this->returned($world, 'card-2')];
        $waiting = $world->desk->book(Selection::of('camera'), $world->span('2027-01-07 09:00', '2027-01-08 09:00'), 'card-1')->id;
        $records = new DbalRenterRecords($world->connection, $world->tables, $world->rentals);
        $mark = static fn (string $id): mixed => $world->connection->fetchOne('SELECT forget_holder FROM '.$world->tables->rentals.' WHERE id = ?', [$id]);

        self::assertSame(0, $mark($first));
        self::assertNull($records->forget($first), 'nobody asked for it');
        $records->markForgotten('card-1');
        self::assertSame([1, 1, 0, 1], [$mark($first), $mark($second), $mark($other), $mark($waiting)]);
        self::assertCount(1, $records->ready(1));
        self::assertSame([], $records->ready(0));
        self::assertCount(2, $records->ready(10));
        self::assertNull($records->forget($waiting), 'not over yet');
        self::assertNull($records->forget('unknown'));

        self::assertSame(['out-1', 'out-2', 'back-1', 'back-2'], $records->forget($first));
        self::assertSame(0, $mark($first));
        self::assertSame([HolderErasure::ERASED, 'card-1', 'card-2'], array_map(static fn (string $id): ?string => $world->rentals->get($id)?->holder, [$first, $second, $other]));
        self::assertSame(['out-1'], $world->rentals->get($second)->handed[0]->evidence->photos ?? null);

        $queries->statements();
        $records->markForgotten("card\n");
        self::assertSame(0, $records->waiting("card\n"));
        self::assertSame([], $queries->statements('SELECT', 'UPDATE'), 'no rental has such a holder');
    }

    public function testTheEquipmentThenItsItemsAreReadBeforeTheWork(): void
    {
        $queries = new RecordingLogger();
        $world = RentalWorld::sqlite($queries);
        $queries->statements();

        $done = $world->rentals->exclusively(['camera'], static fn (): array => $queries->statements('SELECT'));

        self::assertCount(3, $done);
        self::assertStringContainsString($world->tables->equipment.' ', $done[0][0]);
        self::assertStringContainsString($world->tables->items.' ', $done[1][0]);
        self::assertSame([['camera'], ['camera'], [$world->cameras]], array_column($done, 1));

        $world->rentals->occupying('camera', $world->span('2027-01-05 09:00', '2027-01-06 09:00'));
        self::assertStringEndsWith('ORDER BY id', $queries->statements('SELECT * FROM '.$world->tables->rentals)[0][0], 'the same order on every server');
    }

    public function testALockLostClosesTheConnectionOnceItsTransactionIsOver(): void
    {
        $world = RentalWorld::sqlite();
        $deadlock = new DeadlockException(new class('Deadlock found.') extends AbstractException {}, null);
        $fails = static fn (Closure $work): mixed => $world->rentals->exclusively(['camera'], $work);
        $lost = static fn (): never => throw new RuntimeException('SAVEPOINT DOCTRINE_2 does not exist.', previous: $deadlock);

        $world->connection->beginTransaction();
        self::assertSame($deadlock, $this->thrown(static fn (): mixed => $fails($lost)));
        self::assertTrue($world->connection->isConnected(), 'the transaction around is not ours to end');
        $world->connection->rollBack();

        $other = new RuntimeException('The work failed.');
        self::assertSame($other, $this->thrown(static fn (): mixed => $fails(static fn (): never => throw $other)));
        self::assertTrue($world->connection->isConnected());

        self::assertSame($deadlock, $this->thrown(static fn (): mixed => $fails($lost)));
        self::assertFalse($world->connection->isConnected());
    }

    /**
     * @return iterable<string, array{bool, TransactionIsolationLevel, bool}>
     */
    public static function transactions(): iterable
    {
        yield 'none' => [false, TransactionIsolationLevel::REPEATABLE_READ, true];
        yield 'one that sees the commits' => [true, TransactionIsolationLevel::READ_COMMITTED, true];
        yield 'one that keeps an old view' => [true, TransactionIsolationLevel::REPEATABLE_READ, false];
    }

    #[DataProvider('transactions')]
    public function testAServerReadsTheStockAsItIsNow(bool $active, TransactionIsolationLevel $level, bool $accepted): void
    {
        $connection = self::createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
        $connection->method('isTransactionActive')->willReturn($active);
        $connection->method('getTransactionIsolation')->willReturn($level);
        $connection->method('transactional')->willReturn('done');

        if (!$accepted) {
            $this->expectException(LogicException::class);
        }

        self::assertSame('done', $this->rentals($connection)->exclusively(['camera'], static fn (): string => 'done'));
    }

    public function testAnItemThatIsNotATextIsRefused(): void
    {
        $connection = self::createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
        $connection->method('transactional')->willReturnCallback(static fn (Closure $work): mixed => $work($connection));
        $connection->method('fetchFirstColumn')->willReturn([7]);

        $this->expectException(UnexpectedValueException::class);
        $this->rentals($connection)->exclusively(['camera'], static fn (): string => 'not run');
    }

    /**
     * @return iterable<string, array{string, string, int|string|null, string}>
     */
    public static function corrupted(): iterable
    {
        yield 'a status' => ['rentals', 'status', 'lost', 'The status of a rental is not one.'];
        yield 'a creation date' => ['rentals', 'created_at', null, 'A rental has no creation date.'];
        yield 'a condition' => ['returned', 'item_condition', 'eaten', 'The condition of a piece returned is not one.'];
        yield 'a date of return' => ['returned', 'returned_at', null, 'A piece returned has no date.'];
        yield 'a late fee' => ['rentals', 'settled_late_fee', null, 'A settlement has no late fee.'];
        yield 'damages' => ['rentals', 'settled_damages', null, 'A settlement has no damages.'];
    }

    #[DataProvider('corrupted')]
    public function testARowTheBundleDidNotWriteIsRefused(string $table, string $column, int|string|null $value, string $message): void
    {
        $world = RentalWorld::sqlite();
        $rental = $this->returned($world, 'card-1');
        $name = 'rentals' === $table ? $world->tables->rentals : $world->tables->returned;

        // A copy of the table has no constraint left.
        $world->connection->executeStatement(\sprintf('CREATE TABLE copy AS SELECT * FROM %s', $name));
        $world->connection->executeStatement('DROP TABLE '.$name);
        $world->connection->executeStatement(\sprintf('ALTER TABLE copy RENAME TO %s', $name));
        $world->connection->executeStatement(\sprintf('UPDATE %s SET %s = ?', $name, $column), [$value]);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains($message);
        $world->rentals->get($rental);
    }

    /**
     * A rental of two cameras returned and settled, with two photos of each side.
     */
    private function returned(RentalWorld $world, string $holder): string
    {
        $rental = $world->desk->book(Selection::of('camera', 2), new Interval($world->clock->now(), $world->clock->now()->modify('+1 day')), $holder)->id;
        $world->deposits->record($rental, 'envelope');
        $world->counter->handOver($rental, [new PickedPiece($world->cameras, 1, new Evidence(null, ['out-1'])), new PickedPiece($world->cameras, 1, new Evidence(null, ['out-2']))]);
        $world->counter->takeBack($rental, [new CountedPiece($world->cameras, 1, PieceCondition::Good, new Evidence(null, ['back-1'])), new CountedPiece($world->cameras, 1, PieceCondition::Good, new Evidence(null, ['back-2']))]);
        $world->deposits->settle($rental);

        // The next rental does not wait for the hour of turnaround.
        $world->clock->sleep(2 * 3600);

        return $rental;
    }

    /**
     * @param list<RentedLine> $lines
     */
    private function rental(string $id, RentalStatus $status, string $start, string $end, ?string $closed = null, string $created = '2027-01-01 09:00', array $lines = [new RentedLine('camera', 1)], ?string $deposit = null): Rental
    {
        return new Rental($id, 'card-1', new Interval($this->at($start), $this->at($end)), $lines, $status, $this->at($created)->setTimezone(new DateTimeZone('UTC')), reference: 'order-1', depositReference: $deposit, closedAt: null === $closed ? null : $this->at($closed));
    }

    private function at(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date, new DateTimeZone('America/Toronto'));
    }

    private function rentals(Connection $connection): DbalRentals
    {
        return new DbalRentals($connection, new RentalTables(), new StockroomTransactions($connection, new StockroomTables()), new DateTimeZone('UTC'));
    }

    /**
     * @param Closure(): mixed $work
     */
    private function thrown(Closure $work): ?Throwable
    {
        try {
            $work();
        } catch (Throwable $throwable) {
            return $throwable;
        }

        return null;
    }
}
