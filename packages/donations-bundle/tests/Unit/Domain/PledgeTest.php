<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\DonationsBundle\Domain\Donation\PledgeStatus;
use Phil\DonationsBundle\Domain\Exception\DonationRefused;
use Phil\DonationsBundle\Tests\Unit\AssertsRefusal;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Pledge::class)]
final class PledgeTest extends TestCase
{
    use AssertsRefusal;

    public function testTheIdentifierFollowsTheOrderAndTheFund(): void
    {
        $id = Pledge::idFor('A-1', 'general');

        self::assertMatchesRegularExpression(Pledge::ID_PATTERN, $id);
        self::assertSame($id, Pledge::idFor('A-1', 'general'));
        self::assertNotSame($id, Pledge::idFor('A-1', 'drive'));
        self::assertNotSame($id, Pledge::idFor('A-2', 'general'));
        self::assertSame('p'.substr(hash('sha256', "A-1\ngeneral"), 0, 24), $id);
    }

    public function testAPledgeOpened(): void
    {
        $pledge = $this->pledge('2026-01-15 09:30');

        self::assertSame('general', $pledge->fund);
        self::assertSame(2_500, $pledge->amount->minorUnits);
        self::assertSame('customer-1', $pledge->customer);
        self::assertSame(PledgeStatus::Active, $pledge->status());
        self::assertSame(1, $pledge->charges());
        self::assertNull($pledge->cancelledAt());
        self::assertSame('2026-02-15 09:30', $this->local($pledge->nextDueAt()));
        self::assertSame(30_000, $pledge->annualAmount()->minorUnits);
    }

    public function testTheLastDayOfAShorterMonthStandsIn(): void
    {
        $pledge = $this->pledge('2026-01-31 09:30');
        self::assertSame('2026-02-28 09:30', $this->local($pledge->nextDueAt()));

        $pledge->recordCharge($pledge->nextDueAt());
        self::assertSame('2026-03-31 09:30', $this->local($pledge->nextDueAt()));
        self::assertSame(2, $pledge->charges());

        $pledge->recordCharge($pledge->nextDueAt());
        self::assertSame('2026-04-30 09:30', $this->local($pledge->nextDueAt()));
    }

    public function testALeapYear(): void
    {
        self::assertSame('2028-02-29 09:30', $this->local($this->pledge('2028-01-30 09:30')->nextDueAt()));
    }

    public function testTheYearTurns(): void
    {
        $pledge = $this->pledge('2026-12-10 09:30');

        self::assertSame('2027-01-10 09:30', $this->local($pledge->nextDueAt()));
    }

    public function testTheDayIsCountedInTheTimeZoneOfTheStart(): void
    {
        // 23:30 in Toronto on January 31 is February 1 in UTC: the day stays the 31st, in Toronto.
        $pledge = $this->pledge('2026-01-31 23:30');

        self::assertSame('2026-02-28 23:30', $this->local($pledge->nextDueAt()));

        $pledge->recordCharge(new DateTimeImmutable('2026-03-01T04:31:00Z'));
        self::assertSame('2026-03-31 23:30', $this->local($pledge->nextDueAt()));
    }

    public function testAChargeMadeLateKeepsTheDay(): void
    {
        $pledge = $this->pledge('2026-01-15 09:30');
        $pledge->recordCharge(self::at('2026-02-18 12:00'));

        self::assertSame('2026-03-15 09:30', $this->local($pledge->nextDueAt()));
    }

    public function testAChargeMadeLatePastTheNextDayMovesBeyondIt(): void
    {
        $pledge = $this->pledge('2026-01-15 09:30');
        $pledge->recordCharge(self::at('2026-03-20 12:00'));

        self::assertSame('2026-04-15 09:30', $this->local($pledge->nextDueAt()));
    }

    public function testAChargeMadeEarlyCoversTheMonthDue(): void
    {
        $pledge = $this->pledge('2026-01-15 09:30');
        $pledge->recordCharge(self::at('2026-02-10 12:00'));

        self::assertSame('2026-03-15 09:30', $this->local($pledge->nextDueAt()));
    }

    public function testDue(): void
    {
        $pledge = $this->pledge('2026-01-15 09:30');

        self::assertFalse($pledge->isDueAt(self::at('2026-02-15 09:29')));
        self::assertTrue($pledge->isDueAt(self::at('2026-02-15 09:30')));
        self::assertTrue($pledge->isDueAt(self::at('2026-03-01 00:00')));

        $pledge->pause();
        self::assertFalse($pledge->isDueAt(self::at('2026-03-01 00:00')));
    }

    public function testPausedMonthsAreSkipped(): void
    {
        $pledge = $this->pledge('2026-01-15 09:30');
        $pledge->pause();
        self::assertSame(PledgeStatus::Paused, $pledge->status());

        $pledge->resume(self::at('2026-04-20 08:00'));

        self::assertSame(PledgeStatus::Active, $pledge->status());
        self::assertSame('2026-05-15 09:30', $this->local($pledge->nextDueAt()));
    }

    public function testResumedOnItsDayIsDueThatDay(): void
    {
        $pledge = $this->pledge('2026-01-15 09:30');
        $pledge->pause();
        $pledge->resume(self::at('2026-04-15 09:30'));

        self::assertSame('2026-04-15 09:30', $this->local($pledge->nextDueAt()));
    }

    public function testResumedBeforeTheMonthDueKeepsIt(): void
    {
        $pledge = $this->pledge('2026-01-15 09:30');
        $pledge->pause();
        $pledge->resume(self::at('2026-02-01 08:00'));

        self::assertSame('2026-02-15 09:30', $this->local($pledge->nextDueAt()));
    }

    public function testResumedOnTheMomentDueKeepsIt(): void
    {
        $pledge = $this->pledge('2026-01-15 09:30');
        $pledge->pause();
        $pledge->resume(self::at('2026-02-15 09:30'));

        self::assertSame('2026-02-15 09:30', $this->local($pledge->nextDueAt()));
    }

    public function testCancelled(): void
    {
        $pledge = $this->pledge('2026-01-15 09:30');
        $pledge->pause();
        $pledge->cancel(self::at('2026-03-01 10:00'));

        self::assertSame(PledgeStatus::Cancelled, $pledge->status());
        self::assertSame('2026-03-01 10:00', $this->local($pledge->cancelledAt() ?? self::at('2000-01-01 00:00')));
        self::assertFalse($pledge->isDueAt(self::at('2027-01-01 00:00')));
    }

    public function testRestored(): void
    {
        $pledge = Pledge::restore(
            Pledge::idFor('A-1', 'general'),
            'general',
            Money::of(2_500, Currency::of('CAD')),
            null,
            self::at('2026-01-15 09:30'),
            PledgeStatus::Paused,
            self::at('2026-06-15 09:30'),
            5,
            self::at('2026-07-01 00:00'),
        );

        self::assertSame(PledgeStatus::Paused, $pledge->status());
        self::assertSame('2026-06-15 09:30', $this->local($pledge->nextDueAt()));
        self::assertSame(5, $pledge->charges());
        self::assertSame('2026-07-01 00:00', $this->local($pledge->cancelledAt() ?? self::at('2000-01-01 00:00')));
        self::assertNull($pledge->customer);
    }

    /**
     * @param int<1, 2> $months
     */
    #[DataProvider('anchors')]
    public function testTheDayAnotherBillingCountsFrom(string $start, int $charges, string $day, int $months, string $next): void
    {
        $pledge = $this->pledge($start);

        for ($charge = 1; $charge < $charges; ++$charge) {
            $pledge->recordCharge($pledge->nextDueAt());
        }

        [$from, $counted] = $pledge->anchor();

        self::assertSame([$day, $months, $next], [$this->local($from), $counted, $this->local($pledge->nextDueAt())]);
    }

    /**
     * @return iterable<string, array{string, int, string, int<1, 2>, string}>
     */
    public static function anchors(): iterable
    {
        yield 'an ordinary day' => ['2026-03-15 09:30', 1, '2026-03-15 09:30', 1, '2026-04-15 09:30'];
        yield 'the 31st into a month of 30 days' => ['2026-03-31 09:30', 1, '2026-03-31 09:30', 1, '2026-04-30 09:30'];
        yield 'the 31st after a month of 30 days' => ['2026-03-31 09:30', 2, '2026-03-31 09:30', 2, '2026-05-31 09:30'];
        yield 'the 30th into February' => ['2026-01-30 09:30', 1, '2026-01-30 09:30', 1, '2026-02-28 09:30'];
        yield 'the 30th after February' => ['2026-01-30 09:30', 2, '2026-01-30 09:30', 2, '2026-03-30 09:30'];
        yield 'the 29th after February' => ['2026-01-29 09:30', 2, '2026-01-29 09:30', 2, '2026-03-29 09:30'];
        yield 'the 29th in a leap year' => ['2028-01-29 09:30', 2, '2028-02-29 09:30', 1, '2028-03-29 09:30'];
        yield 'into January' => ['2026-12-31 09:30', 1, '2026-12-31 09:30', 1, '2027-01-31 09:30'];
        yield 'across the year' => ['2026-11-30 09:30', 2, '2026-12-30 09:30', 1, '2027-01-30 09:30'];
    }

    public function testAPledgeASubscriptionBillsIsNeverDue(): void
    {
        $pledge = $this->pledge('2026-01-15 09:30');
        self::assertFalse($pledge->anonymous);
        self::assertNull($pledge->subscription());

        $pledge->billThrough('subscription-1');
        self::assertSame('subscription-1', $pledge->subscription());
        self::assertFalse($pledge->isDueAt(self::at('2027-01-01 00:00')));

        $pledge->billThrough(null);
        self::assertTrue($pledge->isDueAt(self::at('2027-01-01 00:00')));
    }

    public function testTheDonorIsForgotten(): void
    {
        $pledge = $this->pledge('2026-01-15 09:30');
        $pledge->pause();
        $pledge->forgetDonor(self::at('2026-02-01 00:00'));

        self::assertSame([PledgeStatus::Cancelled, null, true, '2026-02-01 00:00'], [$pledge->status(), $pledge->customer, $pledge->anonymous, $this->local($pledge->cancelledAt() ?? self::at('2000-01-01'))]);

        $pledge->forgetDonor(self::at('2026-03-01 00:00'));
        self::assertEquals(self::at('2026-02-01 00:00'), $pledge->cancelledAt(), 'A pledge cancelled keeps its date.');
    }

    public function testRestoredWithOneCharge(): void
    {
        $pledge = Pledge::restore(Pledge::idFor('A-1', 'general'), 'general', Money::of(1, Currency::of('CAD')), null, self::at('2026-01-15 09:30'), PledgeStatus::Active, self::at('2026-02-15 09:30'), 1, null);
        self::assertSame([false, null], [$pledge->anonymous, $pledge->subscription()]);

        self::assertSame(1, $pledge->charges());
    }

    public function testRestoredWithoutAChargeIsRefused(): void
    {
        self::assertRefused(static fn (): mixed => Pledge::restore(Pledge::idFor('A-1', 'general'), 'general', Money::of(2_500, Currency::of('CAD')), null, self::at('2026-01-15 09:30'), PledgeStatus::Active, self::at('2026-02-15 09:30'), 0, null), 'was charged at least once');
    }

    #[DataProvider('refusedChanges')]
    public function testARefusedChange(string $change, string $message): void
    {
        $pledge = $this->pledge('2026-01-15 09:30');
        $pledge->cancel(self::at('2026-02-01 00:00'));

        self::assertRefused(static function () use ($change, $pledge): void {
            match ($change) {
                'pause' => $pledge->pause(),
                'resume' => $pledge->resume(self::at('2026-03-01 00:00')),
                default => $pledge->cancel(self::at('2026-03-01 00:00')),
            };
        }, $message);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedChanges(): iterable
    {
        yield 'pausing a cancelled pledge' => ['pause', 'is cancelled: only an active pledge is paused'];
        yield 'resuming a cancelled pledge' => ['resume', 'is cancelled: only a paused pledge is resumed'];
        yield 'cancelling twice' => ['cancel', 'is already cancelled'];
    }

    public function testResumingAnActivePledgeIsRefused(): void
    {
        $this->expectException(DonationRefused::class);

        $this->pledge('2026-01-15 09:30')->resume(self::at('2026-03-01 00:00'));
    }

    #[DataProvider('refused')]
    public function testRefused(string $id, int $amount, string $message): void
    {
        self::assertRefused(static fn (): mixed => new Pledge($id, 'general', Money::of($amount, Currency::of('CAD')), null, self::at('2026-01-15 09:30')), $message);
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function refused(): iterable
    {
        yield 'an identifier that is none' => ['p123', 100, '"p123" is not a pledge identifier.'];
        yield 'an identifier with a new line' => [Pledge::idFor('A-1', 'general')."\n", 100, 'is not a pledge identifier'];
        yield 'nothing given' => [Pledge::idFor('A-1', 'general'), 0, 'gives a positive amount each month'];
    }

    private function pledge(string $start): Pledge
    {
        return new Pledge(Pledge::idFor('A-1', 'general'), 'general', Money::of(2_500, Currency::of('CAD')), 'customer-1', self::at($start));
    }

    private static function at(string $local): DateTimeImmutable
    {
        return new DateTimeImmutable($local, new DateTimeZone('America/Toronto'));
    }

    private function local(DateTimeImmutable $moment): string
    {
        return $moment->setTimezone(new DateTimeZone('America/Toronto'))->format('Y-m-d H:i');
    }
}
