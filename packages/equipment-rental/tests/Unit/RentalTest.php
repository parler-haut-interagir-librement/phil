<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Tests\Unit;

use Closure;
use DateTimeImmutable;
use Phil\EquipmentRental\Evidence;
use Phil\EquipmentRental\HandedPiece;
use Phil\EquipmentRental\LateFee;
use Phil\EquipmentRental\PieceCondition;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\RentedLine;
use Phil\EquipmentRental\ReturnedPiece;
use Phil\EquipmentRental\Selection;
use Phil\EquipmentRental\Settlement;
use Phil\EquipmentRental\Tests\Unit\Fixture\Counter;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\Reservation\Booking;
use Phil\Reservation\Interval;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LateFee::class)]
#[CoversClass(Rental::class)]
final class RentalTest extends TestCase
{
    /**
     * @return iterable<string, array{Closure(): Rental, string}>
     */
    public static function refusedRentals(): iterable
    {
        $span = Counter::march('12:00', '14:00');
        $now = Counter::at(Counter::NOW);
        $lines = [new RentedLine('chairs', 1)];
        $shape = 'The %s is 1 to 128 letters, digits, dots, underscores, colons or hyphens, never an e-mail address.';
        $currency = 'The deposits and the late fees of a rental are in one currency.';
        $usd = Money::of(100, Currency::of('USD'));

        yield 'a bad identifier' => [static fn (): Rental => new Rental('', 'account-7', $span, $lines, RentalStatus::Held, $now), \sprintf($shape, 'identifier of a rental')];
        yield 'an e-mail address as the holder' => [static fn (): Rental => new Rental('r', 'someone@example.org', $span, $lines, RentalStatus::Held, $now), \sprintf($shape, 'holder of a rental')];
        yield 'an e-mail address as the reference' => [static fn (): Rental => new Rental('r', 'account-7', $span, $lines, RentalStatus::Held, $now, reference: 'someone@example.org'), \sprintf($shape, 'reference of a rental')];
        yield 'no line' => [static fn (): Rental => new Rental('r', 'account-7', $span, [], RentalStatus::Held, $now), 'A rental has at least one equipment.'];
        yield 'deposits in two currencies' => [static fn (): Rental => new Rental('r', 'account-7', $span, [new RentedLine('a', 1, $usd), new RentedLine('b', 1, Counter::cad(1))], RentalStatus::Held, $now), $currency];
        yield 'a deposit and a late fee in two currencies' => [static fn (): Rental => new Rental('r', 'account-7', $span, [new RentedLine('a', 1, $usd), new RentedLine('b', 1, null, new LateFee(Counter::cad(1)))], RentalStatus::Held, $now), $currency];
    }

    /**
     * @param Closure(): Rental $rental
     */
    #[DataProvider('refusedRentals')]
    public function testItsValuesAreChecked(Closure $rental, string $message): void
    {
        self::assertSame($message, Counter::invalid($rental));
    }

    public function testAHoldKeepsItsPiecesUntilItsMoment(): void
    {
        $expires = Counter::at('2027-03-01 10:30');
        $held = Counter::written(Counter::march('12:00', '14:00'), RentalStatus::Held, holdExpiresAt: $expires);
        $before = Counter::at('2027-03-01 10:29:59');

        self::assertTrue($held->isLive($before));
        self::assertFalse($held->isLive($expires));
        self::assertEquals([new Booking('rental-1', $held->interval, 2)], $held->bookings('chairs', $before));
        self::assertSame([], $held->bookings('chairs', $expires));
        self::assertSame([], $held->bookings('tables', $before));
        self::assertFalse(Counter::written($held->interval, RentalStatus::Held)->isLive($before));
    }

    /**
     * @return iterable<string, array{RentalStatus, bool}>
     */
    public static function liveStatuses(): iterable
    {
        yield 'confirmed' => [RentalStatus::Confirmed, true];
        yield 'returned' => [RentalStatus::Returned, false];
        yield 'cancelled' => [RentalStatus::Cancelled, false];
        yield 'expired' => [RentalStatus::Expired, false];
    }

    #[DataProvider('liveStatuses')]
    public function testOnlyALiveRentalKeepsPiecesBeforeItLeaves(RentalStatus $status, bool $live): void
    {
        $rental = Counter::written(Counter::march('12:00', '14:00'), $status);

        self::assertSame($live, $rental->isLive(Counter::at(Counter::NOW)));
        self::assertCount($live ? 1 : 0, $rental->bookings('chairs', Counter::at(Counter::NOW)));
    }

    public function testPiecesOutAreKeptFromTheirDepartureToTheEndOrToNow(): void
    {
        $out = $this->out('11:00', 4);

        self::assertSame(['11:00:00 14:00:00 4'], $this->spans($out, '12:00'));
        self::assertSame(['11:00:00 14:00:01 4'], $this->spans($out, '14:00'));
        self::assertSame(['11:00:00 15:00:01 4'], $this->spans($out, '15:00'));
        // One that left after its start still keeps its pieces from its start on.
        self::assertSame(['12:00:00 14:00:00 4'], $this->spans($this->out('12:30', 4), '13:00'));
        self::assertSame([], $out->bookings('tables', $this->time('12:00')));
    }

    public function testPiecesReturnedFreeThemselvesAtTheirReturn(): void
    {
        $rental = $this->out('12:00', 4)
            ->takeBack([$this->back(1, '12:30')], $this->time('12:30'))
            ->takeBack([$this->back(1, '15:00')], $this->time('15:00'));

        self::assertSame(RentalStatus::Out, $rental->status);
        self::assertSame(['12:00:00 12:30:00 1', '12:00:00 15:00:00 1', '12:00:00 16:00:01 2'], $this->spans($rental, '16:00'));
    }

    public function testPiecesDamagedOrLostKeepNothing(): void
    {
        $rental = $this->out('12:00', 3)->takeBack([
            $this->back(1, '13:00', PieceCondition::Damaged),
            $this->back(1, '13:00', PieceCondition::Lost),
            $this->back(1, '13:00'),
        ], $this->time('13:00'));

        self::assertSame(RentalStatus::Returned, $rental->status);
        self::assertSame(['12:00:00 13:00:00 1'], $this->spans($rental, '16:00'));
    }

    public function testAReturnAtTheVerySecondOfTheDepartureStillMakesASpan(): void
    {
        $rental = $this->out('12:00', 1)->takeBack([$this->back(1, '12:00')], $this->time('12:00'));

        self::assertSame(['12:00:00 12:00:01 1'], $this->spans($rental, '12:00'));
    }

    public function testThePiecesStillOutAreCountedByItemWithoutTheirEvidence(): void
    {
        $rental = Counter::written(Counter::march('12:00', '14:00'))->handOver([
            new HandedPiece('chairs', '7', 2, new Evidence('Scratched.')),
            new HandedPiece('chairs', '7', 1),
            new HandedPiece('chairs', '07', 1),
        ], $this->time('12:00'));

        self::assertEquals([new HandedPiece('chairs', '7', 3), new HandedPiece('chairs', '07', 1)], $rental->outstanding());

        $partly = $rental->takeBack([new ReturnedPiece('chairs', '7', 3, PieceCondition::Good, $this->time('13:00'))], $this->time('13:00'));
        self::assertEquals([new HandedPiece('chairs', '07', 1)], $partly->outstanding());
        self::assertNull($partly->closedAt);

        $whole = $partly->takeBack([new ReturnedPiece('chairs', '07', 1, PieceCondition::Lost, $this->time('13:30'))], $this->time('13:30'));
        self::assertSame([], $whole->outstanding());
        self::assertSame(RentalStatus::Returned, $whole->status);
        self::assertEquals($this->time('13:30'), $whole->closedAt);
    }

    public function testItIsOverdueAfterItsEndWhilePiecesAreOut(): void
    {
        $out = $this->out('12:00', 1);

        self::assertFalse($out->isOverdue($this->time('14:00')));
        self::assertTrue($out->isOverdue(Counter::at('2027-03-01 14:00:01')));
        self::assertFalse($out->takeBack([$this->back(1, '15:00')], $this->time('15:00'))->isOverdue($this->time('16:00')));
        self::assertFalse(Counter::written(Counter::march('12:00', '14:00'))->isOverdue($this->time('16:00')));
    }

    public function testItsDepositIsThatOfAllItsPieces(): void
    {
        $span = Counter::march('12:00', '14:00');
        $rental = Counter::written($span, lines: [new RentedLine('a', 3, Counter::cad(1_000)), new RentedLine('b', 5), new RentedLine('c', 2, Counter::cad(50))]);

        self::assertEquals(Counter::cad(3_100), $rental->deposit());
        self::assertNull(Counter::written($span)->deposit());
    }

    public function testItsLateFeeCountsEachPieceAtItsOwnReturnAndThoseStillOutAtNow(): void
    {
        $fee = new LateFee(Counter::cad(100), 60);
        $rental = Counter::written(Counter::march('12:00', '14:00'), lines: [new RentedLine('chairs', 4, null, $fee), new RentedLine('tables', 1)])
            ->handOver([new HandedPiece('chairs', 'chair', 4), new HandedPiece('tables', 'table', 1)], $this->time('12:00'))
            ->takeBack([$this->back(1, '13:00'), $this->back(1, '15:00'), $this->back(1, '15:30', PieceCondition::Lost)], $this->time('15:30'));

        // One on time, one an hour late, one lost in the second hour, one still out in the third.
        self::assertEquals(Counter::cad(100 + 200 + 300), $rental->lateFee($this->time('16:30')));
        self::assertNull(Counter::written(Counter::march('12:00', '14:00'))->lateFee($this->time('16:30')));
    }

    public function testItIsSettledOnceNothingIsLeftToDo(): void
    {
        $fee = new LateFee(Counter::cad(100), 60);
        $span = Counter::march('12:00', '14:00');
        $lines = [new RentedLine('chairs', 1, Counter::cad(500), $fee)];
        $confirmed = Counter::written($span, lines: $lines);
        $out = $confirmed->withDeposit('auth-1')->handOver([new HandedPiece('chairs', 'chair', 1)], $this->time('12:00'));
        $late = $out->takeBack([$this->back(1, '14:01')], $this->time('14:01'));
        $settlement = new Settlement(Counter::cad(500), Counter::cad(100), Counter::cad(0));

        self::assertFalse($confirmed->isSettled());
        self::assertTrue($confirmed->cancel($this->time('11:00'))->isSettled());
        self::assertFalse($confirmed->withDeposit('auth-1')->cancel($this->time('11:00'))->isSettled());
        self::assertTrue($confirmed->withDeposit('auth-1')->cancel($this->time('11:00'))->withoutDeposit()->isSettled());
        self::assertFalse($out->isSettled());
        self::assertFalse($late->isSettled());
        self::assertFalse($late->withoutDeposit()->isSettled());
        self::assertFalse($late->settle($settlement)->isSettled());
        self::assertTrue($late->settle($settlement->collected())->isSettled());
        self::assertTrue($out->withoutDeposit()->takeBack([$this->back(1, '14:00')], $this->time('14:00'))->isSettled());
    }

    public function testAHoldIsConfirmedThenCancelled(): void
    {
        $held = Counter::written(Counter::march('12:00', '14:00'), RentalStatus::Held, holdExpiresAt: $this->time('10:30'));
        $expired = $held->expire($this->time('10:31'));

        self::assertSame(RentalStatus::Expired, $expired->status);
        self::assertEquals($this->time('10:31'), $expired->closedAt);

        $confirmed = $expired->confirm();
        self::assertSame(RentalStatus::Confirmed, $confirmed->status);
        self::assertNull($confirmed->closedAt);
        self::assertNull($held->confirm()->holdExpiresAt);

        $cancelled = $confirmed->cancel($this->time('11:00'));
        self::assertSame(RentalStatus::Cancelled, $cancelled->status);
        self::assertEquals($this->time('11:00'), $cancelled->closedAt);
    }

    /**
     * @return iterable<string, array{RentalStatus, Closure(Rental): Rental, string}>
     */
    public static function refusedChanges(): iterable
    {
        $now = Counter::at(Counter::NOW);
        $span = Counter::march('15:00', '16:00');
        $changes = [
            'confirmed' => [static fn (Rental $rental): Rental => $rental->confirm(), [RentalStatus::Confirmed, RentalStatus::Out, RentalStatus::Returned, RentalStatus::Cancelled]],
            'cancelled' => [static fn (Rental $rental): Rental => $rental->cancel($now), [RentalStatus::Out, RentalStatus::Returned, RentalStatus::Cancelled, RentalStatus::Expired]],
            'expired' => [static fn (Rental $rental): Rental => $rental->expire($now), [RentalStatus::Confirmed, RentalStatus::Out, RentalStatus::Returned, RentalStatus::Cancelled, RentalStatus::Expired]],
            'moved' => [static fn (Rental $rental): Rental => $rental->reschedule($span), [RentalStatus::Returned, RentalStatus::Cancelled]],
            'given a deposit' => [static fn (Rental $rental): Rental => $rental->withDeposit('auth-1'), [RentalStatus::Out, RentalStatus::Returned, RentalStatus::Cancelled, RentalStatus::Expired]],
            'handed over' => [static fn (Rental $rental): Rental => $rental->handOver([new HandedPiece('chairs', 'chair', 1)], $now), [RentalStatus::Held, RentalStatus::Out, RentalStatus::Returned, RentalStatus::Cancelled, RentalStatus::Expired]],
            'taken back' => [static fn (Rental $rental): Rental => $rental->takeBack([new ReturnedPiece('chairs', 'chair', 1, PieceCondition::Good, $now)], $now), [RentalStatus::Held, RentalStatus::Confirmed, RentalStatus::Returned, RentalStatus::Cancelled, RentalStatus::Expired]],
            'settled' => [static fn (Rental $rental): Rental => $rental->settle(new Settlement(Counter::cad(0), Counter::cad(0), Counter::cad(0))), [RentalStatus::Held, RentalStatus::Confirmed, RentalStatus::Out, RentalStatus::Cancelled, RentalStatus::Expired]],
        ];

        foreach ($changes as $change => [$request, $statuses]) {
            foreach ($statuses as $status) {
                yield $status->value.', then '.$change => [$status, $request, \sprintf('A rental %s is not %s.', $status->value, $change)];
            }
        }
    }

    /**
     * @param Closure(Rental): Rental $change
     */
    #[DataProvider('refusedChanges')]
    public function testAChangeItsStateDoesNotAllowIsRefused(RentalStatus $status, Closure $change, string $message): void
    {
        $rental = Counter::written(Counter::march('12:00', '14:00'), $status);

        self::assertSame($message, Counter::invalid(static fn (): Rental => $change($rental)));
    }

    public function testMovingKeepsTheLinesUnlessOthersAreGiven(): void
    {
        $span = Counter::march('15:00', '16:00');
        $confirmed = Counter::written(Counter::march('12:00', '14:00'));
        $lines = [new RentedLine('tables', 1)];

        self::assertSame([$span, $confirmed->lines], [$confirmed->reschedule($span)->interval, $confirmed->reschedule($span)->lines]);
        self::assertSame($lines, $confirmed->reschedule($span, $lines)->lines);
        self::assertSame(RentalStatus::Expired, Counter::written($span, RentalStatus::Expired)->reschedule($span)->status);
        self::assertSame('A rental has at least one equipment.', Counter::invalid(static fn (): Rental => $confirmed->reschedule($span, [])));
        self::assertSame(
            'A deposit is held for these equipments: release it before changing them.',
            Counter::invalid(static fn (): Rental => $confirmed->withDeposit('auth-1')->reschedule($span, $lines)),
        );
        self::assertSame('auth-1', $confirmed->withDeposit('auth-1')->reschedule($span)->depositReference);
        self::assertSame('The deposits and the late fees of a rental are in one currency.', Counter::invalid(static fn (): Rental => $confirmed->reschedule($span, [
            new RentedLine('a', 1, Counter::cad(1)),
            new RentedLine('b', 1, Money::of(1, Currency::of('USD'))),
        ])));
    }

    public function testOnlyTheEndOfARentalThatLeftChanges(): void
    {
        $out = $this->out('12:00', 1);
        $message = 'Only the end of a rental that left changes.';

        self::assertEquals(Counter::march('12:00', '18:00'), $out->reschedule(Counter::march('12:00', '18:00'))->interval);
        self::assertSame($message, Counter::invalid(static fn (): Rental => $out->reschedule(Counter::march('12:01', '18:00'))));
        self::assertSame($message, Counter::invalid(static fn (): Rental => $out->reschedule($out->interval, $out->lines)));
    }

    public function testAReferenceOfADepositHas255BytesAtMost(): void
    {
        $rental = Counter::written(Counter::march('12:00', '14:00'));
        $message = 'The reference of a deposit has from 1 to 255 bytes.';

        self::assertSame(str_repeat('a', 255), $rental->withDeposit(str_repeat('a', 255))->depositReference);
        self::assertSame($message, Counter::invalid(static fn (): Rental => $rental->withDeposit('')));
        self::assertSame($message, Counter::invalid(static fn (): Rental => $rental->withDeposit(str_repeat('a', 256))));
    }

    public function testItsSelectionIsItsLinesWithoutTheirTerms(): void
    {
        self::assertTrue(Counter::written(Counter::march('12:00', '14:00'))->selection()->equals(Selection::of('chairs', 2)));
    }

    /**
     * Chairs from 12:00 to 14:00, handed over at a time.
     */
    private function out(string $at, int $quantity): Rental
    {
        return Counter::written(Counter::march('12:00', '14:00'), lines: [new RentedLine('chairs', $quantity)])
            ->handOver([new HandedPiece('chairs', 'chair', $quantity)], $this->time($at));
    }

    private function back(int $quantity, string $at, PieceCondition $condition = PieceCondition::Good): ReturnedPiece
    {
        return new ReturnedPiece('chairs', 'chair', $quantity, $condition, $this->time($at));
    }

    private function time(string $time): DateTimeImmutable
    {
        return Counter::at('2027-03-01 '.$time);
    }

    /**
     * @return list<string>
     */
    private function spans(Rental $rental, string $now): array
    {
        $written = static fn (Interval $span): string => $span->start->format('H:i:s').' '.$span->end->format('H:i:s');

        return array_map(static fn (Booking $booking): string => $written($booking->interval).' '.$booking->quantity, $rental->bookings('chairs', $this->time($now)));
    }
}
