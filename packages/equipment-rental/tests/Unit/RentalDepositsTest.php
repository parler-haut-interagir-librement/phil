<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Tests\Unit;

use Closure;
use Phil\EquipmentRental\CountedPiece;
use Phil\EquipmentRental\Event\RentalSettled;
use Phil\EquipmentRental\Exception\UnknownRental;
use Phil\EquipmentRental\LateFee;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalDeposits;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\Selection;
use Phil\EquipmentRental\Settlement;
use Phil\EquipmentRental\Tests\Unit\Fixture\Counter;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Projectors at 200 dollars of deposit and 25 dollars for each day late, chairs without terms.
 */
#[CoversClass(LateFee::class)]
#[CoversClass(Settlement::class)]
#[CoversClass(Rental::class)]
#[CoversClass(RentalDeposits::class)]
#[CoversClass(RentalSettled::class)]
final class RentalDepositsTest extends TestCase
{
    private Counter $shop;

    protected function setUp(): void
    {
        $this->shop = new Counter();
        $this->shop->pieces('projectors', 4, deposit: Counter::cad(20_000), lateFee: new LateFee(Counter::cad(2_500)));
        $this->shop->pieces('chairs', 4);
    }

    public function testTheDepositOfEveryPieceIsHeldOnce(): void
    {
        $id = $this->booked(2);

        self::assertSame('auth-1', $this->shop->deposits->hold($id)->depositReference);
        self::assertSame('auth-1', $this->shop->rental($id)->depositReference);
        self::assertSame('auth-1', $this->shop->deposits->hold($id)->depositReference);
        self::assertSame(['hold 40000'], $this->shop->provider->calls);
    }

    public function testNothingIsHeldForARentalWithoutADeposit(): void
    {
        $id = $this->booked(1, 'chairs');

        self::assertNull($this->shop->deposits->hold($id)->depositReference);
        self::assertSame([], $this->shop->provider->calls);
        self::assertSame('The rental asks for no deposit, or has one already.', Counter::invalid(fn (): Rental => $this->shop->deposits->record($id, 'cash-1')));
    }

    public function testNothingIsAskedOfTheProviderForARentalClosed(): void
    {
        $id = $this->booked();
        $this->shop->desk->cancel($id);

        self::assertSame('A rental cancelled is not given a deposit.', Counter::invalid(fn (): Rental => $this->shop->deposits->hold($id)));
        self::assertSame([], $this->shop->provider->calls);
    }

    public function testAHoldThatFailedIsAskedForAgain(): void
    {
        $id = $this->booked();
        $this->failing(fn (): Rental => $this->shop->deposits->hold($id));
        self::assertNull($this->shop->rental($id)->depositReference);

        self::assertSame('auth-1', $this->shop->deposits->hold($id)->depositReference);
        self::assertSame(['hold 20000', 'hold 20000'], $this->shop->provider->calls);
    }

    public function testADepositHeldForARentalCancelledMeanwhileIsReleased(): void
    {
        $id = $this->booked();
        $this->shop->provider->during = fn (): Rental => $this->shop->desk->cancel($id);

        self::assertSame('A rental cancelled is not given a deposit.', Counter::invalid(fn (): Rental => $this->shop->deposits->hold($id)));
        self::assertSame(['hold 20000', 'release auth-1'], $this->shop->provider->calls);
        self::assertNull($this->shop->rental($id)->depositReference);
    }

    public function testADepositWrittenDownMeanwhileIsNeverReplaced(): void
    {
        $id = $this->booked();
        $this->shop->provider->during = fn (): Rental => $this->shop->deposits->record($id, 'cash-1');

        self::assertSame('The rental was given another deposit in the meantime.', Counter::invalid(fn (): Rental => $this->shop->deposits->hold($id)));
        self::assertSame(['hold 20000', 'release auth-1'], $this->shop->provider->calls);
        self::assertSame('cash-1', $this->shop->rental($id)->depositReference);
    }

    public function testADepositThatChangedMeanwhileIsReleased(): void
    {
        $id = $this->booked();
        $this->shop->provider->during = fn (): Rental => $this->shop->desk->reschedule($id, Counter::march('10:00', '14:00'), Selection::of('projectors', 2));

        self::assertSame('The deposit of the rental changed in the meantime: try again.', Counter::invalid(fn (): Rental => $this->shop->deposits->hold($id)));
        self::assertSame(['hold 20000', 'release auth-1'], $this->shop->provider->calls);
        self::assertSame('auth-2', $this->shop->deposits->hold($id)->depositReference);
    }

    public function testADepositTakenByHandIsWrittenDownOnce(): void
    {
        $id = $this->booked();

        self::assertSame('cash-1', $this->shop->deposits->record($id, 'cash-1')->depositReference);
        self::assertSame('The rental asks for no deposit, or has one already.', Counter::invalid(fn (): Rental => $this->shop->deposits->record($id, 'cash-2')));
        self::assertSame([], $this->shop->provider->calls);
    }

    public function testTheDepositOfARentalThatDidNotLeaveIsReleased(): void
    {
        $id = $this->booked();
        $this->shop->deposits->hold($id);
        $this->shop->desk->cancel($id);
        $this->failing(fn (): Rental => $this->shop->deposits->release($id));
        self::assertSame('auth-1', $this->shop->rental($id)->depositReference);

        self::assertNull($this->shop->deposits->release($id)->depositReference);
        self::assertNull($this->shop->deposits->release($id)->depositReference);
        self::assertSame(['hold 20000', 'release auth-1', 'release auth-1'], $this->shop->provider->calls);
    }

    public function testTheDepositOfARentalThatLeftWaitsForItsSettlement(): void
    {
        $id = $this->booked();
        $this->shop->deposits->hold($id);
        $this->shop->counter->handOver($id);

        self::assertSame('The deposit of a rental that left is released when it is settled.', Counter::invalid(fn (): Rental => $this->shop->deposits->release($id)));
        self::assertSame('A rental out is not settled.', Counter::invalid(fn (): Rental => $this->shop->deposits->settle($id)));
        self::assertSame(['hold 20000'], $this->shop->provider->calls);
        self::assertNull($this->shop->rental($id)->settlement);
    }

    public function testTheLateFeeAndTheDamagesAreChargedToTheDeposit(): void
    {
        $id = $this->returned(26 * 3_600);
        $settlement = $this->shop->deposits->settle($id, Counter::cad(4_000))->settlement;

        self::assertEquals(new Settlement(Counter::cad(20_000), Counter::cad(5_000), Counter::cad(4_000), true), $settlement);
        self::assertEquals($settlement, $this->shop->rental($id)->settlement);
        self::assertSame(['hold 20000', 'charge auth-1 9000'], $this->shop->provider->calls);
        self::assertEquals([new RentalSettled($id, 'order-42')], $this->shop->events->flush());

        // Settled once: neither the provider nor the listeners hear of it again.
        self::assertEquals($settlement, $this->shop->deposits->settle($id, Counter::cad(1))->settlement);
        self::assertCount(2, $this->shop->provider->calls);
        self::assertSame([], $this->shop->events->flush());
    }

    public function testTheLateFeeStopsAtTheReturnNotAtTheSettlement(): void
    {
        $id = $this->returned(3_600);
        $this->shop->clock->sleep(10 * 86_400);

        self::assertEquals(Counter::cad(2_500), $this->shop->deposits->settle($id)->settlement?->lateFee);
    }

    public function testWhatTheDepositDoesNotCoverIsDue(): void
    {
        $id = $this->returned(0);

        self::assertEquals(Counter::cad(5_000), $this->shop->deposits->settle($id, Counter::cad(25_000))->settlement?->due);
        self::assertSame(['hold 20000', 'charge auth-1 20000'], $this->shop->provider->calls);
    }

    public function testADepositWithNothingToChargeIsReleased(): void
    {
        $id = $this->returned(0);

        self::assertTrue($this->shop->deposits->settle($id)->settlement?->collected);
        self::assertSame(['hold 20000', 'release auth-1'], $this->shop->provider->calls);
    }

    public function testASettlementThatFailedKeepsItsAmounts(): void
    {
        $id = $this->returned(0);
        $this->failing(fn (): Rental => $this->shop->deposits->settle($id, Counter::cad(4_000)));
        self::assertFalse($this->shop->rental($id)->settlement?->collected);
        self::assertFalse($this->shop->rental($id)->isSettled());
        self::assertSame([], $this->shop->events->flush());

        $settlement = $this->shop->deposits->settle($id, Counter::cad(9_000))->settlement;
        self::assertEquals([Counter::cad(4_000), true], [$settlement?->damages, $settlement?->collected]);
        self::assertSame(['hold 20000', 'charge auth-1 4000', 'charge auth-1 4000'], $this->shop->provider->calls);
        self::assertEquals([new RentalSettled($id, 'order-42')], $this->shop->events->flush());
    }

    public function testTwoSettlementsAtOnceChargeTheSameAndAreAnnouncedOnce(): void
    {
        $id = $this->returned(0);
        $this->shop->provider->during = fn (): Rental => $this->shop->deposits->settle($id, Counter::cad(9_000));

        self::assertEquals(Counter::cad(4_000), $this->shop->deposits->settle($id, Counter::cad(4_000))->settlement?->damages);
        self::assertSame(['hold 20000', 'charge auth-1 4000', 'charge auth-1 4000'], $this->shop->provider->calls);
        self::assertEquals([new RentalSettled($id, 'order-42')], $this->shop->events->flush());
    }

    public function testDamagesWithoutADepositAreAllDue(): void
    {
        $id = $this->booked(1, 'chairs');
        $this->shop->counter->handOver($id);
        $this->shop->counter->takeBack($id, [new CountedPiece('chairs')]);

        self::assertSame('A rental without a deposit, a late fee or damages has nothing to settle.', Counter::invalid(fn (): Rental => $this->shop->deposits->settle($id)));
        $settlement = $this->shop->deposits->settle($id, Counter::cad(700))->settlement;
        self::assertEquals([Counter::cad(0), Counter::cad(700), true], [$settlement?->charged, $settlement?->due, $settlement?->collected]);
        self::assertSame([], $this->shop->provider->calls);
    }

    public function testDamagesAreAnAmountInTheCurrencyOfTheRental(): void
    {
        $id = $this->returned(0);
        $message = 'The amounts of a settlement are not negative and are in one currency.';

        self::assertSame($message, Counter::invalid(fn (): Rental => $this->shop->deposits->settle($id, Counter::cad(-1))));
        self::assertSame($message, Counter::invalid(fn (): Rental => $this->shop->deposits->settle($id, Money::of(1, Currency::of('USD')))));
        self::assertNull($this->shop->rental($id)->settlement);
    }

    public function testAnUnknownRentalIsRefused(): void
    {
        $this->expectExceptionObject(UnknownRental::rental());
        $this->shop->deposits->hold('nothing');
    }

    private function booked(int $quantity = 1, string $equipment = 'projectors'): string
    {
        return $this->shop->desk->book(Selection::of($equipment, $quantity), Counter::march('10:00', '14:00'), 'account-7', 'order-42')->id;
    }

    /**
     * A projector handed over with its deposit, and back so many seconds after its end.
     */
    private function returned(int $late): string
    {
        $id = $this->booked();
        $this->shop->deposits->hold($id);
        $this->shop->counter->handOver($id);
        $this->shop->clock->sleep(4 * 3_600 + $late);
        self::assertSame(RentalStatus::Returned, $this->shop->counter->takeBack($id, [new CountedPiece('projectors')])->status);
        $this->shop->events->flush();

        return $id;
    }

    /**
     * @param Closure(): mixed $request
     */
    private function failing(Closure $request): void
    {
        $this->shop->provider->fails = true;

        try {
            $request();
            self::fail('The failure of the provider was hidden.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The provider does not answer.', $runtimeException->getMessage());
        } finally {
            $this->shop->provider->fails = false;
        }
    }
}
