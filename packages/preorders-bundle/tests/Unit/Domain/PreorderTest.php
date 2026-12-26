<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Tests\Unit\Domain;

use Closure;
use DateTimeImmutable;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\PreordersBundle\Domain\Delivery;
use Phil\PreordersBundle\Domain\Exception\InvalidPreorder;
use Phil\PreordersBundle\Domain\Exception\PreorderRefused;
use Phil\PreordersBundle\Domain\Preorder;
use Phil\PreordersBundle\Domain\PreorderLine;
use Phil\PreordersBundle\Domain\PreorderState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Preorder::class)]
#[CoversClass(PreorderLine::class)]
#[CoversClass(PreorderRefused::class)]
#[CoversClass(InvalidPreorder::class)]
final class PreorderTest extends TestCase
{
    public function testAPlacedPreorderIsOpen(): void
    {
        $at = new DateTimeImmutable('2026-12-01 10:00');
        $preorder = Preorder::place('1', 'deck', [$this->now('pdf'), self::later('box', 2)], Money::of(2_000, Currency::of('CAD')), $at);

        self::assertSame('1', $preorder->orderNumber);
        self::assertSame('deck', $preorder->releaseKey);
        self::assertSame($at, $preorder->placedAt);
        self::assertSame(PreorderState::Open, $preorder->state());
        self::assertNull($preorder->closedAt());
        self::assertNull($preorder->remindedAt());
        self::assertFalse($preorder->remindersStopped());
        self::assertSame(['pdf', 'box'], array_map(static fn (PreorderLine $line): string => $line->reference, $preorder->lines()));
        self::assertSame(2, $preorder->lines()[1]->quantity);
    }

    public function testLinesOnPurchaseLeaveAtOnceAndTheOthersOnceBilled(): void
    {
        $preorder = Preorder::place('1', 'deck', [$this->now('pdf'), self::later('box')], Money::of(2_000, Currency::of('CAD')), new DateTimeImmutable());

        self::assertTrue($preorder->mayDeliver('pdf'));
        self::assertFalse($preorder->mayDeliver('box'));
        self::assertFalse($preorder->mayDeliver('other'));

        $at = new DateTimeImmutable('2027-03-01');
        $preorder->notice($at);
        $preorder->bill($at);

        self::assertSame(PreorderState::Billed, $preorder->state());
        self::assertSame($at, $preorder->closedAt());
        self::assertTrue($preorder->mayDeliver('pdf'));
        self::assertTrue($preorder->mayDeliver('box'));
    }

    /**
     * @return iterable<string, array{Closure(Preorder, DateTimeImmutable): void, PreorderState, bool}>
     */
    public static function closings(): iterable
    {
        yield 'withdrawn' => [static fn (Preorder $p, DateTimeImmutable $at) => $p->withdraw($at), PreorderState::Withdrawn, false];
        yield 'cancelled' => [static fn (Preorder $p, DateTimeImmutable $at) => $p->cancel($at), PreorderState::Cancelled, false];
        yield 'lapsed' => [static fn (Preorder $p, DateTimeImmutable $at) => $p->lapse($at), PreorderState::Lapsed, true];
    }

    /**
     * @param Closure(Preorder, DateTimeImmutable): void $method
     */
    #[DataProvider('closings')]
    public function testAClosedPreorderHoldsItsLinesBack(Closure $method, PreorderState $state, bool $purchased): void
    {
        $preorder = Preorder::place('1', 'deck', [$this->now('pdf'), self::later('box')], Money::of(2_000, Currency::of('CAD')), new DateTimeImmutable());
        $at = new DateTimeImmutable('2027-01-01');

        $method($preorder, $at);

        self::assertSame($state, $preorder->state());
        self::assertSame($at, $preorder->closedAt());
        self::assertSame($purchased, $preorder->mayDeliver('pdf'));
        self::assertFalse($preorder->mayDeliver('box'));
    }

    /**
     * @return iterable<string, array{Closure(Preorder, DateTimeImmutable): void, string}>
     */
    public static function stepsOnAClosedPreorder(): iterable
    {
        yield 'withdraw' => [static fn (Preorder $p, DateTimeImmutable $at) => $p->withdraw($at), 'be withdrawn'];
        yield 'bill' => [static fn (Preorder $p, DateTimeImmutable $at) => $p->bill($at), 'be billed'];
        yield 'lapse' => [static fn (Preorder $p, DateTimeImmutable $at) => $p->lapse($at), 'lapse'];
        yield 'cancel' => [static fn (Preorder $p, DateTimeImmutable $at) => $p->cancel($at), 'be cancelled'];
        yield 'request the notice' => [static fn (Preorder $p, DateTimeImmutable $at) => $p->requestNotice($at), 'be noticed'];
        yield 'notice' => [static fn (Preorder $p, DateTimeImmutable $at) => $p->notice($at), 'be noticed'];
        yield 'reminder' => [static fn (Preorder $p, DateTimeImmutable $at) => $p->remind($at), 'be reminded'];
    }

    /**
     * @param Closure(Preorder, DateTimeImmutable): void $method
     */
    #[DataProvider('stepsOnAClosedPreorder')]
    public function testAClosedPreorderRefusesEveryStep(Closure $method, string $step): void
    {
        $preorder = Preorder::place('1', 'deck', [self::later('box')], Money::of(2_000, Currency::of('CAD')), new DateTimeImmutable());
        $preorder->notice(new DateTimeImmutable('2027-01-01'));
        $preorder->bill(new DateTimeImmutable('2027-01-01'));

        $this->expectExceptionObject(PreorderRefused::preorder('1', PreorderState::Billed, $step));
        $method($preorder, new DateTimeImmutable('2027-01-02'));
    }

    public function testTheMessageOfARefusal(): void
    {
        self::assertSame('The pre-order 1 is billed: it cannot be changed.', PreorderRefused::preorder('1', PreorderState::Billed, 'be changed')->getMessage());
    }

    public function testAnOpenPreorderMayChangeItsLines(): void
    {
        $preorder = Preorder::place('1', 'deck', [self::later('box')], Money::of(2_000, Currency::of('CAD')), new DateTimeImmutable());

        $preorder->change([self::later('box', 3), $this->now('pdf')], $this->cad(1_500), $this->cad(0));

        self::assertSame(3, $preorder->lines()[0]->quantity);
        self::assertSame('pdf', $preorder->lines()[1]->reference);
        self::assertEquals($this->cad(1_500), $preorder->announcedTotal());
    }

    public function testAClosedPreorderKeepsItsLines(): void
    {
        $preorder = Preorder::place('1', 'deck', [self::later('box')], Money::of(2_000, Currency::of('CAD')), new DateTimeImmutable());
        $preorder->withdraw(new DateTimeImmutable());

        $this->expectExceptionObject(PreorderRefused::preorder('1', PreorderState::Withdrawn, 'be changed'));
        $preorder->change([self::later('box', 2)], $this->cad(2_000), $this->cad(0));
    }

    public function testAChangeIsCheckedAsAPlacement(): void
    {
        $preorder = Preorder::place('1', 'deck', [self::later('box')], Money::of(2_000, Currency::of('CAD')), new DateTimeImmutable());

        $this->expectExceptionObject(InvalidPreorder::because('The pre-order 1 waits for nothing: at least one line is delivered on release.'));
        $preorder->change([$this->now('box')], $this->cad(2_000), $this->cad(0));
    }

    public function testAPreorderWaitsForSomething(): void
    {
        $this->expectExceptionObject(InvalidPreorder::because('The pre-order 1 waits for nothing: at least one line is delivered on release.'));
        Preorder::place('1', 'deck', [$this->now('pdf')], Money::of(2_000, Currency::of('CAD')), new DateTimeImmutable());
    }

    public function testAPreorderHasLines(): void
    {
        $this->expectExceptionObject(InvalidPreorder::because('The pre-order 1 holds 1 to 100 lines, not 0.'));
        Preorder::place('1', 'deck', [], Money::of(2_000, Currency::of('CAD')), new DateTimeImmutable());
    }

    public function testAPreorderHoldsAHundredLinesAtMost(): void
    {
        $lines = array_map(static fn (int $i): PreorderLine => self::later('p'.$i), range(1, 100));
        self::assertCount(100, Preorder::place('1', 'deck', $lines, Money::of(2_000, Currency::of('CAD')), new DateTimeImmutable())->lines());

        $this->expectExceptionObject(InvalidPreorder::because('The pre-order 1 holds 1 to 100 lines, not 101.'));
        Preorder::place('1', 'deck', [...$lines, self::later('p101')], Money::of(2_000, Currency::of('CAD')), new DateTimeImmutable());
    }

    public function testAReferenceIsNamedOnce(): void
    {
        $this->expectExceptionObject(InvalidPreorder::because('The pre-order 1 names a reference twice.'));
        Preorder::place('1', 'deck', [self::later('box'), $this->now('box')], Money::of(2_000, Currency::of('CAD')), new DateTimeImmutable());
    }

    public function testARestoredPreorderIsTakenAsKept(): void
    {
        $closed = new DateTimeImmutable('2027-01-01');
        $noticed = new DateTimeImmutable('2026-12-31');
        $reminded = new DateTimeImmutable('2026-12-20');
        $requested = new DateTimeImmutable('2026-12-30');
        $due = new DateTimeImmutable('2027-01-02');
        $billingDue = new DateTimeImmutable('2027-01-03');
        $preorder = Preorder::restore('1', 'deck', [self::later('box')], new DateTimeImmutable('2026-12-01'), $this->cad(1_500), PreorderState::Lapsed, $noticed, $closed, $reminded, true, $requested, $due, $billingDue);

        self::assertSame($reminded, $preorder->remindedAt());
        self::assertTrue($preorder->remindersStopped());
        self::assertSame(PreorderState::Lapsed, $preorder->state());
        self::assertSame($noticed, $preorder->noticedAt());
        self::assertSame($requested, $preorder->noticeRequestedAt());
        self::assertFalse($preorder->awaitsNotice());
        self::assertSame($due, $preorder->cancellationDueAt());
        self::assertSame($billingDue, $preorder->billingDueAt());
        self::assertSame($closed, $preorder->closedAt());
        self::assertEquals($this->cad(1_500), $preorder->announcedTotal());
    }

    public function testThePlacementKeepsTheAnnouncedTotal(): void
    {
        $preorder = Preorder::place('1', 'deck', [self::later('box')], $this->cad(2_500), new DateTimeImmutable());

        self::assertEquals($this->cad(2_500), $preorder->announcedTotal());
        self::assertNull($preorder->noticedAt());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function totalsNotAnnounced(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
    }

    #[DataProvider('totalsNotAnnounced')]
    public function testThePlacementAnnouncesAPositiveTotal(int $minorUnits): void
    {
        $this->expectExceptionObject(InvalidPreorder::because(\sprintf('The pre-order 1 announces a positive total, not %s.', $this->cad($minorUnits)->toDecimal())));
        Preorder::place('1', 'deck', [self::later('box')], $this->cad($minorUnits), new DateTimeImmutable());
    }

    public function testAChangeAnnouncesAPositiveTotal(): void
    {
        $preorder = Preorder::place('1', 'deck', [self::later('box')], $this->cad(2_000), new DateTimeImmutable());

        $this->expectExceptionObject(InvalidPreorder::because('The pre-order 1 announces a positive total, not 0.00.'));
        $preorder->change([self::later('box', 2)], $this->cad(0), $this->cad(0));
    }

    public function testTheBuyerIsToldOnce(): void
    {
        $preorder = Preorder::place('1', 'deck', [self::later('box')], $this->cad(2_000), new DateTimeImmutable());
        $at = new DateTimeImmutable('2027-03-01');
        $preorder->notice($at);

        self::assertSame($at, $preorder->noticedAt());
        self::assertSame(PreorderState::Open, $preorder->state());

        $this->expectExceptionObject(PreorderRefused::alreadyNoticed('1'));
        $preorder->notice($at);
    }

    public function testTheNoticeIsAskedForUntilTheBuyerIsTold(): void
    {
        $preorder = Preorder::place('1', 'deck', [self::later('box')], $this->cad(2_000), new DateTimeImmutable());
        $at = new DateTimeImmutable('2027-03-01');
        self::assertTrue($preorder->awaitsNotice());

        $preorder->requestNotice($at);
        self::assertSame($at, $preorder->noticeRequestedAt());
        self::assertTrue($preorder->awaitsNotice());
        self::assertNull($preorder->noticedAt());

        $preorder->requestNotice(null);
        self::assertNull($preorder->noticeRequestedAt());

        $preorder->notice($at);
        self::assertFalse($preorder->awaitsNotice());

        $this->expectExceptionObject(PreorderRefused::alreadyNoticed('1'));
        $preorder->requestNotice($at);
    }

    public function testNoBalanceBeforeTheNotice(): void
    {
        $preorder = Preorder::place('1', 'deck', [self::later('box')], $this->cad(2_000), new DateTimeImmutable());

        try {
            $preorder->bill(new DateTimeImmutable('2027-03-01'));
            self::fail('Billed without a notice.');
        } catch (PreorderRefused $preorderRefused) {
            self::assertSame('The buyer of the pre-order 1 is not told its release is out yet: its balance waits.', $preorderRefused->getMessage());
        }

        self::assertSame(PreorderState::Open, $preorder->state());
        self::assertNull($preorder->closedAt());
    }

    public function testTheBuyerIsRemindedUntilTheyStopTheReminders(): void
    {
        $preorder = Preorder::place('1', 'deck', [self::later('box')], $this->cad(2_000), new DateTimeImmutable());
        $first = new DateTimeImmutable('2027-01-18');
        $preorder->remind($first);
        self::assertSame($first, $preorder->remindedAt());

        $second = new DateTimeImmutable('2027-01-25');
        $preorder->remind($second);
        self::assertSame($second, $preorder->remindedAt());

        $preorder->stopReminders();
        self::assertTrue($preorder->remindersStopped());

        try {
            $preorder->remind(new DateTimeImmutable('2027-01-30'));
            self::fail('Reminded after stopping the reminders.');
        } catch (PreorderRefused $preorderRefused) {
            self::assertSame('The buyer of the pre-order 1 stopped its reminders.', $preorderRefused->getMessage());
        }

        self::assertSame($second, $preorder->remindedAt());
    }

    public function testRemindersAreStoppedWhateverTheState(): void
    {
        $preorder = Preorder::place('1', 'deck', [self::later('box')], $this->cad(2_000), new DateTimeImmutable());
        $preorder->withdraw(new DateTimeImmutable('2027-01-02'));
        $preorder->stopReminders();
        $preorder->stopReminders();

        self::assertTrue($preorder->remindersStopped());
    }

    public function testTheMessageOfASecondNotice(): void
    {
        self::assertSame('The buyer of the pre-order 1 is already told its release is out.', PreorderRefused::alreadyNoticed('1')->getMessage());
    }

    public function testTheLowestTotalHoldsOnlyForWhatWasAlreadyOrdered(): void
    {
        $preorder = Preorder::place('1', 'deck', [self::later('box', 2)], $this->cad(2_000), new DateTimeImmutable());

        $preorder->change([self::later('box', 2)], $this->cad(2_400), $this->cad(0));
        self::assertEquals($this->cad(2_000), $preorder->announcedTotal());

        $preorder->change([self::later('box', 3)], $this->cad(3_600), $this->cad(1_200));
        self::assertEquals($this->cad(3_200), $preorder->announcedTotal());
        self::assertSame(3, $preorder->lines()[0]->quantity);

        $preorder->change([self::later('box', 3), self::later('cards')], $this->cad(3_100), $this->cad(500));
        self::assertEquals($this->cad(3_100), $preorder->announcedTotal());

        $preorder->change([self::later('box')], $this->cad(3_200), $this->cad(0));
        self::assertEquals($this->cad(3_100), $preorder->announcedTotal());

        $preorder->change([self::later('box')], $this->cad(1_000), $this->cad(0));
        self::assertEquals($this->cad(1_000), $preorder->announcedTotal());

        $preorder->change([self::later('box', 2)], $this->cad(2_000), $this->cad(2_000));
        self::assertEquals($this->cad(2_000), $preorder->announcedTotal());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function sharesNotAdded(): iterable
    {
        yield 'negative' => [-1];
        yield 'above the total' => [2_001];
    }

    #[DataProvider('sharesNotAdded')]
    public function testAChangeAddsAtMostItsTotal(int $minorUnits): void
    {
        $preorder = Preorder::place('1', 'deck', [self::later('box')], $this->cad(1_000), new DateTimeImmutable());

        try {
            $preorder->change([self::later('box', 2)], $this->cad(2_000), $this->cad($minorUnits));
            self::fail('The share added was taken.');
        } catch (InvalidPreorder $invalidPreorder) {
            self::assertSame(\sprintf('The pre-order 1 adds 0 to 20.00, not %s.', $this->cad($minorUnits)->toDecimal()), $invalidPreorder->getMessage());
        }

        self::assertSame(1, $preorder->lines()[0]->quantity);
        self::assertEquals($this->cad(1_000), $preorder->announcedTotal());
    }

    public function testACancellationIsToldUntilItIsConfirmed(): void
    {
        $at = new DateTimeImmutable('2027-03-01 09:00:00 UTC');
        $preorder = Preorder::place('1', 'deck', [self::later('box')], $this->cad(1_000), $at);
        self::assertFalse($preorder->awaitsCancellationNotice());

        $preorder->cancel($at);
        self::assertTrue($preorder->awaitsCancellationNotice());
        self::assertEquals($at, $preorder->cancellationDueAt());

        $preorder->retryCancellationNotice($at->modify('+1 hour'));
        self::assertEquals($at->modify('+1 hour'), $preorder->cancellationDueAt());
        self::assertEquals($at, $preorder->closedAt());

        $preorder->confirmCancellation();
        self::assertFalse($preorder->awaitsCancellationNotice());
        self::assertNull($preorder->cancellationDueAt());
    }

    /**
     * @return iterable<string, array{callable(Preorder, DateTimeImmutable): void, string}>
     */
    public static function cancellationSteps(): iterable
    {
        yield 'told again' => [static fn (Preorder $p, DateTimeImmutable $at) => $p->retryCancellationNotice($at), 'have its cancellation told again'];
        yield 'confirmed' => [static fn (Preorder $p) => $p->confirmCancellation(), 'have its cancellation confirmed'];
    }

    #[DataProvider('cancellationSteps')]
    public function testAPreorderNotCancelledHasNoCancellationToTell(callable $step, string $name): void
    {
        $at = new DateTimeImmutable('2027-03-01 09:00:00 UTC');
        $preorder = Preorder::place('1', 'deck', [self::later('box')], $this->cad(1_000), $at);
        $preorder->withdraw($at);

        $this->expectExceptionObject(PreorderRefused::preorder('1', PreorderState::Withdrawn, $name));
        $step($preorder, $at);
    }

    /**
     * @return iterable<string, array{callable(Preorder, DateTimeImmutable): void}>
     */
    public static function billings(): iterable
    {
        yield 'billed' => [static fn (Preorder $p, DateTimeImmutable $at) => $p->bill($at)];
        yield 'lapsed' => [static fn (Preorder $p, DateTimeImmutable $at) => $p->lapse($at)];
    }

    #[DataProvider('billings')]
    public function testABillingIsToldUntilItIsConfirmed(callable $close): void
    {
        $at = new DateTimeImmutable('2027-03-01 09:00:00 UTC');
        $preorder = Preorder::place('1', 'deck', [self::later('box')], $this->cad(1_000), $at);
        $preorder->notice($at);
        self::assertFalse($preorder->awaitsBillingNotice());

        $close($preorder, $at);
        self::assertTrue($preorder->awaitsBillingNotice());
        self::assertEquals($at, $preorder->billingDueAt());
        self::assertFalse($preorder->awaitsCancellationNotice());

        $preorder->retryBillingNotice($at->modify('+1 hour'));
        self::assertEquals($at->modify('+1 hour'), $preorder->billingDueAt());
        self::assertEquals($at, $preorder->closedAt());

        $preorder->confirmBilling();
        self::assertFalse($preorder->awaitsBillingNotice());
        self::assertNull($preorder->billingDueAt());
    }

    /**
     * @return iterable<string, array{callable(Preorder, DateTimeImmutable): void, string}>
     */
    public static function billingSteps(): iterable
    {
        yield 'told again' => [static fn (Preorder $p, DateTimeImmutable $at) => $p->retryBillingNotice($at), 'have its billing told again'];
        yield 'confirmed' => [static fn (Preorder $p) => $p->confirmBilling(), 'have its billing confirmed'];
    }

    #[DataProvider('billingSteps')]
    public function testAPreorderNotBilledHasNoBillingToTell(callable $step, string $name): void
    {
        $at = new DateTimeImmutable('2027-03-01 09:00:00 UTC');
        $preorder = Preorder::place('1', 'deck', [self::later('box')], $this->cad(1_000), $at);
        $preorder->cancel($at);
        self::assertFalse($preorder->awaitsBillingNotice());

        $this->expectExceptionObject(PreorderRefused::preorder('1', PreorderState::Cancelled, $name));
        $step($preorder, $at);
    }

    public function testTheUnitsAChangeAdds(): void
    {
        $preorder = Preorder::place('1', 'deck', [self::later('box', 2), $this->now('pdf')], $this->cad(2_000), new DateTimeImmutable());

        self::assertSame([], $preorder->addedUnits([self::later('box', 2), $this->now('pdf')]));
        self::assertSame([], $preorder->addedUnits([self::later('box')]));
        self::assertSame(['box' => 1, 'cards' => 4], $preorder->addedUnits([self::later('box', 3), self::later('cards', 4), $this->now('pdf')]));
    }

    public function testALineBuysAtLeastOne(): void
    {
        self::assertSame(1, self::later('box', 1)->quantity);

        $this->expectExceptionObject(InvalidPreorder::because('The line box of a pre-order buys at least one, not 0.'));
        self::later('box', 0);
    }

    public function testALineNamesWhatItBuys(): void
    {
        self::assertSame(255, \strlen(self::later(str_repeat('a', 255))->reference));

        $this->expectExceptionObject(InvalidPreorder::because('A pre-order line names what it buys in 1 to 255 bytes.'));
        self::later(str_repeat('a', 256));
    }

    public function testALineWithoutReferenceIsRefused(): void
    {
        $this->expectException(InvalidPreorder::class);
        self::later('');
    }

    private function now(string $reference, int $quantity = 1): PreorderLine
    {
        return new PreorderLine($reference, $quantity, Delivery::OnPurchase);
    }

    private static function later(string $reference, int $quantity = 1): PreorderLine
    {
        return new PreorderLine($reference, $quantity, Delivery::OnRelease);
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
