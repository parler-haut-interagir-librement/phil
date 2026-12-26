<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Application;

use Closure;
use Doctrine\DBAL\Exception as DatabaseFailure;
use Phil\BookingBundle\Application\Exception\AppointmentRefused;
use Phil\BookingBundle\Application\Exception\GuestRefused;
use Phil\BookingBundle\Application\GuestBookings;
use Phil\BookingBundle\Domain\CancellationReason;
use Phil\BookingBundle\Domain\ChargeReason;
use Phil\BookingBundle\Domain\DepositState;
use Phil\BookingBundle\Domain\Event\AppointmentBooked;
use Phil\BookingBundle\Domain\Event\AppointmentCancelled;
use Phil\BookingBundle\Domain\Model\GuestAppointment;
use Phil\BookingBundle\Domain\Model\SessionPackage;
use Phil\BookingBundle\Domain\Model\TimeProposal;
use Phil\BookingBundle\Domain\ProposalStatus;
use Phil\BookingBundle\Domain\ValueObject\Charge;
use Phil\BookingBundle\Domain\ValueObject\Deposit;
use Phil\BookingBundle\Tests\Fixture\World;
use Phil\ReservationBundle\Application\Exception\ReservationRefused;
use Phil\ReservationBundle\Domain\Event\ReservationCancelled;
use Phil\ReservationBundle\Domain\Event\ReservationConfirmed;
use Phil\ReservationBundle\Domain\Model\Reservation;
use Phil\ReservationBundle\Domain\Status\ReservationStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(GuestBookings::class)]
#[CoversClass(GuestRefused::class)]
#[CoversClass(GuestAppointment::class)]
#[CoversClass(AppointmentBooked::class)]
#[CoversClass(AppointmentCancelled::class)]
#[CoversClass(Deposit::class)]
final class GuestBookingsTest extends TestCase
{
    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testAnAppointmentIsHeldThenBookedAndTold(): void
    {
        $booked = $this->world->bookings->book('consultation', World::at('2027-03-03 10:00'), World::guest(note: 'Ring twice'), 60);
        $reservation = $this->world->reservation($booked->reservation);

        self::assertSame(ReservationStatus::Confirmed, $reservation->status());
        self::assertNull($reservation->holder());
        self::assertSame(['consultation', 'Ada Lovelace', 'ada@example.org', 'Ring twice', 'en'], [$booked->type, $booked->name, $booked->email, $booked->note, $booked->locale]);
        self::assertEquals(World::at('2027-03-03 11:00'), $booked->endsAt());
        self::assertEquals($this->world->clock->now(), $booked->bookedAt);
        self::assertSame([null, null, null, null, null], [$booked->entry(), $booked->link(), $booked->package(), $booked->deposit(), $booked->depositState()]);
        self::assertEquals([new AppointmentBooked($booked->reservation, 'consultation')], $this->world->dispatcher->of(AppointmentBooked::class));
        self::assertSame($booked, $this->world->bookings->get($booked->reservation));
    }

    public function testTheFirstLengthIsTakenWhenNoneIsAsked(): void
    {
        $booked = $this->world->bookings->book('consultation', World::at('2027-03-03 10:00'), World::guest());

        self::assertEquals(World::at('2027-03-03 10:30'), $booked->endsAt());
    }

    public function testAnAppointmentOfTheApplicationIsUnknown(): void
    {
        $reservation = $this->world->appointments->book('consultation', World::at('2027-03-03 10:00'));

        $this->assertGuestRefused('unknown', fn (): GuestAppointment => $this->world->bookings->get($reservation->id));
    }

    public function testAStartNowOrPastIsNotBooked(): void
    {
        $this->world->travel('2027-03-03 10:00');

        $this->assertGuestRefused('start', fn (): GuestAppointment => $this->world->bookings->book('consultation', World::at('2027-03-03 10:00'), World::guest()));
        $this->assertGuestRefused('start', fn (): GuestAppointment => $this->world->bookings->book('consultation', World::at('2027-03-03 09:30'), World::guest()));
        self::assertSame(0, $this->world->count('phil_reservation'));

        $this->world->clock->modify('-1 second');
        self::assertSame('consultation', $this->world->bookings->book('consultation', World::at('2027-03-03 10:00'), World::guest())->type);
    }

    public function testAnAppointmentWithDepositIsHeldUntilItIsPaid(): void
    {
        $held = $this->withDeposit();

        self::assertSame(ReservationStatus::Held, $this->world->reservation($held->reservation)->status());
        self::assertSame(DepositState::Awaited, $held->depositState());
        self::assertEquals(World::dollars('20.00'), $held->deposit());
        self::assertSame([], $this->world->dispatcher->of(AppointmentBooked::class));

        self::assertSame('https://pay.example/booking-deposit-'.$held->reservation, $this->world->bookings->payDeposit($held->reservation, 'https://example.org/back'));
        self::assertEquals([[new Deposit($held->reservation, 'coaching', World::dollars('20.00'), 'ada@example.org'), 'https://example.org/back']], $this->world->deposits->asked);

        self::assertTrue($this->world->bookings->depositPaid($held->reservation));
        self::assertTrue($this->world->bookings->depositPaid($held->reservation));
        self::assertSame(ReservationStatus::Confirmed, $this->world->reservation($held->reservation)->status());
        self::assertSame(DepositState::Paid, $this->reread($held)->depositState());
        self::assertEquals([new AppointmentBooked($held->reservation, 'coaching')], $this->world->dispatcher->of(AppointmentBooked::class));
        self::assertSame([], $this->world->deposits->refunded);
    }

    public function testADepositIsPaidOnlyWhileItIsAwaited(): void
    {
        $free = $this->world->bookings->book('consultation', World::at('2027-03-03 13:00'), World::guest());
        $this->assertGuestRefused('deposit', fn (): string => $this->world->bookings->payDeposit($free->reservation, '/'));
        $this->assertGuestRefused('deposit', fn (): bool => $this->world->bookings->depositPaid($free->reservation));

        $held = $this->withDeposit();
        $this->assertGuestRefused('deposit', fn (): string => $this->world->bareBookings()->payDeposit($held->reservation, '/'));

        $this->world->clock->modify('+15 minutes');
        $this->assertGuestRefused('not_live', fn (): string => $this->world->bookings->payDeposit($held->reservation, '/'));

        $paid = $this->withDeposit('2027-03-04 10:00');
        $this->world->bookings->depositPaid($paid->reservation);
        $this->assertGuestRefused('deposit', fn (): string => $this->world->bookings->payDeposit($paid->reservation, '/'));
        self::assertSame([], $this->world->deposits->asked);
    }

    public function testADepositPaidAfterTheHoldBooksATimeStillFree(): void
    {
        $held = $this->withDeposit();
        $this->expire();
        self::assertSame(DepositState::Lapsed, $this->reread($held)->depositState());

        self::assertTrue($this->world->bookings->depositPaid($held->reservation));
        self::assertSame(DepositState::Paid, $this->reread($held)->depositState());
        self::assertSame(ReservationStatus::Confirmed, $this->world->reservation($held->reservation)->status());
        self::assertCount(1, $this->world->dispatcher->of(AppointmentBooked::class));
    }

    public function testADepositPaidAfterTheTimeWasTakenIsGivenBack(): void
    {
        $held = $this->withDeposit();
        $this->expire();
        $this->world->bookings->book('consultation', World::at('2027-03-03 10:00'), World::guest('Bob'));

        self::assertFalse($this->world->bookings->depositPaid($held->reservation));
        self::assertFalse($this->world->bookings->depositPaid($held->reservation));
        self::assertSame(['booking-deposit-refund-'.$held->reservation], $this->world->deposits->refunded);
        self::assertSame(DepositState::Refunded, $this->reread($held)->depositState());
    }

    public function testADepositPaidAfterTheCancellationIsGivenBack(): void
    {
        $held = $this->withDeposit();
        self::assertNull($this->world->bookings->cancel($held->reservation));
        self::assertSame(DepositState::Lapsed, $this->reread($held)->depositState());

        self::assertFalse($this->world->bookings->depositPaid($held->reservation));
        self::assertSame(['booking-deposit-refund-'.$held->reservation], $this->world->deposits->refunded);
    }

    public function testADepositIsGivenBackOnTheLastSecondOfTheNoticeAndKeptAfter(): void
    {
        $onTime = $this->paidDeposit('2027-03-03 10:00');
        $late = $this->paidDeposit('2027-03-03 11:00');

        $this->world->travel('2027-03-02 10:00');
        self::assertNull($this->world->bookings->cancel($onTime->reservation, CancellationReason::ScheduleConflict));
        self::assertSame(DepositState::Refunded, $this->reread($onTime)->depositState());
        self::assertSame(CancellationReason::ScheduleConflict, $this->reread($onTime)->cancellationReason());

        $this->world->travel('2027-03-02 11:00:01');
        self::assertNull($this->world->bookings->cancel($late->reservation));
        self::assertSame(DepositState::Kept, $this->reread($late)->depositState());
        self::assertFalse($this->world->bookings->depositPaid($late->reservation));
        self::assertSame(['booking-deposit-refund-'.$onTime->reservation], $this->world->deposits->refunded);
        self::assertSame([], $this->world->charges->charges);
        self::assertEquals([
            new AppointmentCancelled($onTime->reservation, 'coaching', false, CancellationReason::ScheduleConflict),
            new AppointmentCancelled($late->reservation, 'coaching', false, null),
        ], $this->world->dispatcher->of(AppointmentCancelled::class));
    }

    public function testTheOrganiserGivesADepositBackWheneverTheyCancel(): void
    {
        $late = $this->paidDeposit('2027-03-03 10:00');
        $this->world->travel('2027-03-03 09:59');
        $this->world->bookings->cancel($late->reservation, byOrganiser: true);
        self::assertSame(DepositState::Refunded, $this->reread($late)->depositState());

        $missed = $this->paidDeposit('2027-03-03 11:00');
        $this->world->travel('2027-03-03 11:10');
        $this->world->bookings->noShow($missed->reservation);
        self::assertSame(DepositState::Kept, $this->reread($missed)->depositState());
        $this->world->bookings->cancel($missed->reservation, byOrganiser: true);
        self::assertSame(DepositState::Refunded, $this->reread($missed)->depositState());
        self::assertSame(['booking-deposit-refund-'.$late->reservation, 'booking-deposit-refund-'.$missed->reservation], $this->world->deposits->refunded);
        self::assertTrue($this->world->dispatcher->of(AppointmentCancelled::class)[0]->byOrganiser);
    }

    public function testARefundThatFailsIsAskedAgain(): void
    {
        $paid = $this->paidDeposit('2027-03-03 10:00');
        $missed = $this->paidDeposit('2027-03-02 10:00');
        $this->world->deposits->down = true;
        $this->world->bookings->cancel($paid->reservation);

        self::assertSame(ReservationStatus::Cancelled, $this->world->reservation($paid->reservation)->status());
        self::assertSame(DepositState::Paid, $this->reread($paid)->depositState());
        self::assertCount(1, $this->world->dispatcher->of(AppointmentCancelled::class));
        self::assertSame(['give back the deposit'], $this->world->logger->failures);
        self::assertSame($paid->reservation, $this->world->logger->contexts[0]['about']);
        self::assertSame('The provider is down.', $this->world->logger->lastException()?->getMessage());

        $this->world->travel('2027-03-02 12:00');
        $this->world->bookings->noShow($missed->reservation);
        $this->world->bookings->cancel($missed->reservation, byOrganiser: true);
        self::assertSame(DepositState::Paid, $this->reread($missed)->depositState());

        $this->world->deposits->down = false;
        self::assertFalse($this->world->bookings->depositPaid($paid->reservation));
        self::assertFalse($this->world->bookings->depositPaid($paid->reservation));
        self::assertFalse($this->world->bookings->depositPaid($missed->reservation));
        self::assertSame(['booking-deposit-refund-'.$paid->reservation, 'booking-deposit-refund-'.$missed->reservation], $this->world->deposits->refunded);
    }

    public function testAFeeIsChargedPastTheNotice(): void
    {
        $booked = $this->world->bookings->book('consultation', World::at('2027-03-02 10:00'), World::guest(), holder: 'user-1');
        $this->world->travel('2027-03-02 09:00');
        $charge = $this->world->bookings->cancel($booked->reservation);

        self::assertEquals(new Charge(ChargeReason::LateCancellation, $booked->reservation, 'user-1', World::dollars('25.00')), $charge);
        self::assertSame([$charge], $this->world->charges->charges);
        $this->assertGuestRefused('not_live', fn (): ?Charge => $this->world->bookings->cancel($booked->reservation));
        self::assertCount(1, $this->world->dispatcher->of(AppointmentCancelled::class));
    }

    public function testAnAppointmentStartedIsChangedByTheOrganiserOnly(): void
    {
        $booked = $this->world->bookings->book('consultation', World::at('2027-03-02 10:00'), World::guest());
        $this->world->travel('2027-03-02 10:00');

        $this->assertGuestRefused('started', fn (): ?Charge => $this->world->bookings->cancel($booked->reservation));
        $this->assertGuestRefused('started', fn (): GuestAppointment => $this->world->bookings->move($booked->reservation, World::at('2027-03-03 10:00')));
        self::assertNull($this->world->bookings->cancel($booked->reservation, byOrganiser: true));
        self::assertSame(ReservationStatus::Cancelled, $this->world->reservation($booked->reservation)->status());
    }

    public function testATypeNotCancelledOnlineIsCancelledByTheOrganiser(): void
    {
        $booked = $this->world->bookings->book('firm', World::at('2027-03-02 10:00'), World::guest());

        $this->assertGuestRefused('not_cancellable', fn (): ?Charge => $this->world->bookings->cancel($booked->reservation));
        $this->world->bookings->cancel($booked->reservation, byOrganiser: true);
        self::assertSame(ReservationStatus::Cancelled, $this->world->reservation($booked->reservation)->status());
    }

    public function testAMissedAppointmentIsChargedOrItsDepositKept(): void
    {
        $free = $this->world->bookings->book('consultation', World::at('2027-03-02 10:00'), World::guest());
        $deposit = $this->paidDeposit('2027-03-02 11:00');
        $this->sell();
        $prepaid = $this->world->bookings->book('consultation', World::at('2027-03-02 13:00'), World::guest(), holder: 'user-1', package: $this->package()->id);
        $this->world->travel('2027-03-02 13:00');

        self::assertEquals(new Charge(ChargeReason::NoShow, $free->reservation, null, World::dollars('40.00')), $this->world->bookings->noShow($free->reservation));
        self::assertNull($this->world->bookings->noShow($deposit->reservation));
        self::assertNull($this->world->bookings->noShow($prepaid->reservation));
        self::assertSame(DepositState::Kept, $this->reread($deposit)->depositState());
        self::assertNull($this->reread($free)->depositState());
        self::assertSame(1, $this->world->packages->left($this->package()));
    }

    public function testAnAppointmentIsMovedWithItsLength(): void
    {
        $booked = $this->world->bookings->book('consultation', World::at('2027-03-03 10:00'), World::guest(), 60);
        $version = $booked->version();
        $moved = $this->world->bookings->move($booked->reservation, World::at('2027-03-04 14:00'));

        self::assertEquals(World::at('2027-03-04 15:00'), $moved->endsAt());
        self::assertEquals(World::at('2027-03-04 14:00'), $this->world->reservation($booked->reservation)->interval()->start);
        self::assertGreaterThan($version, $this->reread($booked)->version());
        self::assertEquals(World::at('2027-03-04 15:00'), $this->reread($booked)->endsAt());
        $this->assertGuestRefused('start', fn (): GuestAppointment => $this->world->bookings->move($booked->reservation, World::at('2027-03-01 07:00')));
    }

    public function testAnAppointmentIsMovedOnceItsDepositIsPaid(): void
    {
        $held = $this->withDeposit();
        $this->assertGuestRefused('deposit_first', fn (): GuestAppointment => $this->world->bookings->move($held->reservation, World::at('2027-03-04 14:00')));

        $this->world->clock->modify('+15 minutes');
        $this->assertGuestRefused('not_live', fn (): GuestAppointment => $this->world->bookings->move($held->reservation, World::at('2027-03-04 14:00')));
    }

    public function testAPrivateTypeOpensByALinkCountedOnce(): void
    {
        $this->assertGuestRefused('private', fn (): GuestAppointment => $this->world->bookings->book('private', World::at('2027-03-03 10:00'), World::guest()));
        $link = $this->world->invitations->link('private', World::at('2027-03-10 00:00'));
        $booked = $this->world->bookings->book('private', World::at('2027-03-03 10:00'), World::guest(), link: $link->id);

        self::assertSame($link->id, $booked->link());
        self::assertSame(1, $link->uses());
        $this->assertGuestRefused('link', fn (): GuestAppointment => $this->world->bookings->book('private', World::at('2027-03-03 11:00'), World::guest(), link: $link->id));
        self::assertSame(ReservationStatus::Cancelled, $this->lastHold()->status());
    }

    public function testALinkUnknownOfAnotherTypeRevokedOrExpiredBooksNothing(): void
    {
        $other = $this->world->invitations->link('consultation', World::at('2027-03-10 00:00'));
        $revoked = $this->world->invitations->link('private', World::at('2027-03-10 00:00'));
        $this->world->invitations->revoke($revoked->id);
        $expired = $this->world->invitations->link('private', World::at('2027-03-01 07:30'));
        $this->world->travel('2027-03-01 07:30');

        foreach (['unknown', $other->id, $revoked->id, $expired->id] as $link) {
            $this->assertGuestRefused('link', fn (): GuestAppointment => $this->world->bookings->book('private', World::at('2027-03-03 10:00'), World::guest(), link: $link));
        }

        self::assertSame([0, 0, 0], [$other->uses(), $revoked->uses(), $expired->uses()]);
        self::assertSame(0, $this->world->count(GuestAppointment::TABLE));
        self::assertTrue($this->world->appointments->isFree('private', World::at('2027-03-03 10:00')));
    }

    public function testTheUseOfALinkIsGivenBackWhenTheDepositIsNotPaid(): void
    {
        $link = $this->world->invitations->link('coaching', World::at('2027-03-10 00:00'));
        $held = $this->world->bookings->book('coaching', World::at('2027-03-03 10:00'), World::guest(), link: $link->id);
        self::assertSame(1, $link->uses());

        $this->expire();
        self::assertSame(0, $link->uses());
        self::assertNull($this->reread($held)->link());

        $this->world->bookings->release($held->reservation);
        self::assertSame(0, $link->uses());
    }

    public function testOnlyAnExpiredHoldOfThePageIsReleased(): void
    {
        $link = $this->world->invitations->link('coaching', World::at('2027-03-10 00:00'));
        $held = $this->world->bookings->book('coaching', World::at('2027-03-03 10:00'), World::guest(), link: $link->id);
        $this->world->bookings->release($held->reservation);
        $this->world->bookings->release('unknown');

        self::assertSame(1, $link->uses());
        self::assertSame(DepositState::Awaited, $held->depositState());
    }

    public function testTheQuestionsAreAnsweredOnceTheTimeIsHeld(): void
    {
        $booked = $this->world->bookings->book('intake', World::at('2027-03-03 10:00'), World::guest(locale: 'fr'), answers: ['goal' => 'Sleep'], holder: 'user-1');

        self::assertSame('entry-1', $booked->entry());
        self::assertSame(['entry-1' => ['intake', ['goal' => 'Sleep'], 'fr', 'user-1']], $this->world->questions->entries);

        $this->world->bookings->book('consultation', World::at('2027-03-03 11:00'), World::guest(), answers: ['goal' => 'Sleep']);
        self::assertCount(1, $this->world->questions->entries);

        $this->expectException(ReservationRefused::class);
        $this->world->bookings->book('intake', World::at('2027-03-03 10:00'), World::guest());
    }

    public function testASessionPaysAndIsGivenBackOnTime(): void
    {
        $this->sell();
        $package = $this->package();
        $first = $this->world->bookings->book('coaching', World::at('2027-03-03 10:00'), World::guest(), holder: 'user-1', package: $package->id);

        self::assertSame($package->id, $first->package());
        self::assertNull($first->depositState());
        self::assertSame(ReservationStatus::Confirmed, $this->world->reservation($first->reservation)->status());
        self::assertSame(1, $this->world->packages->left($package));

        $this->world->bookings->cancel($first->reservation);
        self::assertSame(2, $this->world->packages->left($package));
        self::assertSame($package->id, $this->reread($first)->package());

        $late = $this->world->bookings->book('consultation', World::at('2027-03-03 12:00'), World::guest(), holder: 'user-1', package: $package->id);
        $byOrganiser = $this->world->bookings->book('consultation', World::at('2027-03-03 13:00'), World::guest(), holder: 'user-1', package: $package->id);
        $this->world->travel('2027-03-03 11:00');
        self::assertNull($this->world->bookings->cancel($late->reservation));
        self::assertSame(0, $this->world->packages->left($package));
        $this->world->bookings->cancel($byOrganiser->reservation, byOrganiser: true);
        self::assertSame(1, $this->world->packages->left($package));
    }

    public function testAPackageOfAnotherPersonPaysNothing(): void
    {
        $this->sell();
        $package = $this->package();

        foreach ([null, 'user-2'] as $holder) {
            $this->assertGuestRefused('package', fn (): GuestAppointment => $this->world->bookings->book('consultation', World::at('2027-03-03 10:00'), World::guest(), holder: $holder, package: $package->id));
        }

        $this->assertGuestRefused('package', fn (): GuestAppointment => $this->world->bareBookings()->book('consultation', World::at('2027-03-03 10:00'), World::guest(), holder: 'user-1', package: $package->id));
        self::assertSame(2, $this->world->packages->left($package));
        self::assertSame(0, $this->world->count(GuestAppointment::TABLE));
        self::assertSame([], $this->world->logger->failures);
    }

    public function testEverythingTakenIsGivenBackWhenTheSessionIsRefused(): void
    {
        $this->sell(1);
        $link = $this->world->invitations->link('intake', World::at('2027-03-10 00:00'), 5);
        $this->world->bookings->book('consultation', World::at('2027-03-03 09:00'), World::guest(), holder: 'user-1', package: $this->package()->id);

        $this->assertGuestRefused('package_spent', fn (): GuestAppointment => $this->world->bookings->book('intake', World::at('2027-03-03 10:00'), World::guest(), link: $link->id, holder: 'user-1', package: $this->package()->id));

        self::assertSame(0, $link->uses());
        self::assertSame([], $this->world->questions->entries);
        self::assertSame(1, $this->world->count(GuestAppointment::TABLE));
        self::assertSame(ReservationStatus::Cancelled, $this->lastHold()->status());
        self::assertSame([], $this->world->logger->failures);
        self::assertTrue($this->world->appointments->isFree('intake', World::at('2027-03-03 10:00')));
    }

    public function testEverythingTakenIsGivenBackWhenTheConfirmationFails(): void
    {
        $this->sell();
        $link = $this->world->invitations->link('intake', World::at('2027-03-10 00:00'));
        $this->world->dispatcher->on(ReservationConfirmed::class, static fn (): never => throw new RuntimeException('A listener failed.'));

        try {
            $this->world->bookings->book('intake', World::at('2027-03-03 10:00'), World::guest(), link: $link->id, holder: 'user-1', package: $this->package()->id);
            self::fail('The failure is told.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('A listener failed.', $runtimeException->getMessage());
        }

        self::assertSame([0, 2, [], 0], [$link->uses(), $this->world->packages->left($this->package()), $this->world->questions->entries, $this->world->count(GuestAppointment::TABLE)]);
        self::assertSame(ReservationStatus::Cancelled, $this->lastHold()->status());
    }

    public function testWhatCannotBeUndoneIsLoggedAndTheFirstFailureTold(): void
    {
        $this->world->dispatcher->on(ReservationConfirmed::class, static fn (): never => throw new RuntimeException('A listener failed.'));
        $this->world->dispatcher->on(ReservationCancelled::class, static fn (): never => throw new RuntimeException('Another one too.'));

        try {
            $this->world->bookings->book('consultation', World::at('2027-03-03 10:00'), World::guest());
            self::fail('The failure is told.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('A listener failed.', $runtimeException->getMessage());
        }

        self::assertSame(['cancel the hold'], $this->world->logger->failures);
        self::assertSame('Another one too.', $this->world->logger->lastException()?->getMessage());
    }

    public function testTheEndOfTheHoldGivesBackWhatAClosedUnitOfWorkCouldNot(): void
    {
        $this->sell();
        $link = $this->world->invitations->link('consultation', World::at('2027-03-10 00:00'), 5);
        $this->world->bookings->book('consultation', World::at('2027-03-03 09:00'), World::guest(), link: $link->id);
        // The session is spent, then the confirmation fails and closes the unit of work, as a lost connection does.
        $connection = $this->world->entityManager->getConnection();
        $connection->executeStatement("CREATE TRIGGER refuse BEFORE UPDATE OF status ON phil_reservation WHEN NEW.status = 'confirmed' BEGIN SELECT RAISE(ABORT, 'refused'); END");

        try {
            $this->world->bookings->book('consultation', World::at('2027-03-03 10:00'), World::guest(), link: $link->id, holder: 'user-1', package: $this->package()->id);
            self::fail('The failure is told.');
        } catch (DatabaseFailure) {
            self::assertFalse($this->world->entityManager->isOpen());
        }

        self::assertSame(['give back the link and the session'], $this->world->logger->failures);
        $connection->executeStatement('DROP TRIGGER refuse');
        $next = new World($connection, create: false);
        self::assertSame(2, $next->count(GuestAppointment::TABLE));
        $package = $next->packages->of('user-1')[0];
        self::assertSame(1, $next->packages->left($package));

        $next->clock->modify('+15 minutes');
        self::assertSame(1, $next->reservations->expireHolds());
        $next->bookings->release($next->guests->about('user-1')[0]->reservation);
        self::assertSame(2, $next->packages->left($package));
        self::assertSame(1, $next->links->get($link->id)?->uses());
        self::assertNull($next->guests->about('user-1')[0]->package());
    }

    public function testARowThatIsNotSavedTakesNoSessionAndGivesTheLinkBack(): void
    {
        $this->sell();
        $link = $this->world->invitations->link('consultation', World::at('2027-03-10 00:00'));
        $connection = $this->world->entityManager->getConnection();
        $connection->executeStatement("CREATE TRIGGER refuse BEFORE INSERT ON phil_booking_appointment BEGIN SELECT RAISE(ABORT, 'refused'); END");

        try {
            $this->world->bookings->book('consultation', World::at('2027-03-03 10:00'), World::guest(), link: $link->id, holder: 'user-1', package: $this->package()->id);
            self::fail('The failure is told.');
        } catch (DatabaseFailure) {
            self::assertSame(['cancel the hold'], $this->world->logger->failures);
        }

        $next = new World($connection, create: false);
        self::assertSame(0, $next->links->get($link->id)?->uses());
        self::assertSame(2, $next->packages->left($next->packages->of('user-1')[0]));
    }

    public function testAProposalIsAcceptedOnce(): void
    {
        $proposal = $this->proposal();
        $this->assertGuestRefused('start', fn (): GuestAppointment => $this->world->bookings->accept($proposal->id, World::at('2027-03-03 12:00'), World::guest()));
        $booked = $this->world->bookings->accept($proposal->id, World::at('2027-03-03 11:00'), World::guest());

        self::assertEquals(World::at('2027-03-03 12:00'), $booked->endsAt());
        $this->world->entityManager->clear();
        $proposal = $this->world->proposals->get($proposal->id);
        self::assertSame([ProposalStatus::Accepted, $booked->reservation], [$proposal?->status(), $proposal?->reservation()]);
        self::assertInstanceOf(TimeProposal::class, $proposal);
        self::assertEquals([new AppointmentBooked($booked->reservation, 'consultation')], $this->world->dispatcher->of(AppointmentBooked::class));
        $this->assertGuestRefused('proposal', fn (): GuestAppointment => $this->world->bookings->accept($proposal->id, World::at('2027-03-03 10:00'), World::guest()));
        $this->assertGuestRefused('proposal', fn (): GuestAppointment => $this->world->bookings->accept('unknown', World::at('2027-03-03 10:00'), World::guest()));
    }

    public function testAProposalAnsweredMeanwhileIsClosed(): void
    {
        $proposal = $this->proposal();
        // Another process answered, after this one read the row.
        $this->world->entityManager->getConnection()->executeStatement("UPDATE phil_booking_proposal SET status = 'accepted'");

        $this->assertGuestRefused('proposal', fn (): GuestAppointment => $this->world->bookings->accept($proposal->id, World::at('2027-03-03 10:00'), World::guest()));
        self::assertSame(0, $this->world->count('phil_reservation'));
    }

    public function testAProposalWhoseTimeIsTakenStaysOpen(): void
    {
        $proposal = $this->proposal();
        $this->world->bookings->book('consultation', World::at('2027-03-03 10:00'), World::guest('Bob'), 60);

        try {
            $this->world->bookings->accept($proposal->id, World::at('2027-03-03 10:00'), World::guest());
            self::fail('The time is taken.');
        } catch (ReservationRefused) {
            self::assertTrue($proposal->isOpen($this->world->clock->now()));
        }

        $this->world->bookings->accept($proposal->id, World::at('2027-03-03 11:00'), World::guest());
        self::assertSame(ProposalStatus::Accepted, $proposal->status());
    }

    public function testAListenerThatFailsUndoesNothing(): void
    {
        $proposal = $this->proposal();
        $this->world->dispatcher->on(AppointmentBooked::class, static fn (): never => throw new RuntimeException('The mail server is down.'));

        try {
            $this->world->bookings->accept($proposal->id, World::at('2027-03-03 10:00'), World::guest());
            self::fail('The failure is told.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The mail server is down.', $runtimeException->getMessage());
        }

        self::assertSame(ProposalStatus::Accepted, $proposal->status());
        self::assertNotNull($proposal->reservation());
        self::assertSame(ReservationStatus::Confirmed, $this->world->reservation($proposal->reservation())->status());
        self::assertSame([], $this->world->dispatcher->of(ReservationCancelled::class));
    }

    public function testTheAnswersOfAProposalAreKept(): void
    {
        $proposal = $this->world->invitations->propose('intake', [World::at('2027-03-03 10:00')], World::at('2027-03-02 10:00'));
        $this->world->bookings->accept($proposal->id, World::at('2027-03-03 10:00'), World::guest(), ['goal' => 'Sleep']);

        self::assertSame(['entry-1' => ['intake', ['goal' => 'Sleep'], 'en', null]], $this->world->questions->entries);
    }

    public function testATypeWithoutAPageIsRefused(): void
    {
        $this->expectExceptionObject(AppointmentRefused::unknownType('other'));

        $this->world->bookings->book('other', World::at('2027-03-03 10:00'), World::guest());
    }

    public function testTheOptionalServicesAreOptional(): void
    {
        $bookings = $this->world->bareBookings();
        $booked = $bookings->book('intake', World::at('2027-03-03 10:00'), World::guest());
        self::assertNull($booked->entry());
        $bookings->cancel($booked->reservation);

        $held = $bookings->book('coaching', World::at('2027-03-03 11:00'), World::guest());
        self::assertTrue($bookings->depositPaid($held->reservation));
        $bookings->cancel($held->reservation);
        self::assertSame(DepositState::Refunded, $held->depositState());
    }

    public function testAHoldTheOrganiserCancelsHasNoDepositToGiveBack(): void
    {
        $held = $this->withDeposit();
        $this->world->bookings->cancel($held->reservation, byOrganiser: true);

        self::assertSame(DepositState::Lapsed, $this->reread($held)->depositState());
        self::assertSame([], $this->world->deposits->refunded);
    }

    public function testAnAppointmentWithoutDepositHasNoneToGiveBack(): void
    {
        $booked = $this->world->bookings->book('consultation', World::at('2027-03-03 10:00'), World::guest());
        $this->world->bookings->cancel($booked->reservation, byOrganiser: true);

        self::assertNull($this->reread($booked)->depositState());
        self::assertSame([], $this->world->deposits->refunded);
    }

    public function testAnAppointmentWhoseReservationIsGoneIsLeftAsItIs(): void
    {
        $held = $this->withDeposit();
        $this->world->entityManager->getConnection()->executeStatement('DELETE FROM phil_reservation');
        $this->world->entityManager->clear();

        $this->world->bookings->release($held->reservation);
        self::assertSame(DepositState::Awaited, $this->reread($held)->depositState());

        self::assertFalse($this->world->bookings->depositPaid($held->reservation));
        self::assertSame(['booking-deposit-refund-'.$held->reservation], $this->world->deposits->refunded);
    }

    public function testAnApplicationThatNoLongerSellsPackagesOrKeepsALogCancels(): void
    {
        $this->sell();
        $booked = $this->world->bookings->book('consultation', World::at('2027-03-03 10:00'), World::guest(), holder: 'user-1', package: $this->package()->id);
        $this->world->bareBookings()->cancel($booked->reservation);
        self::assertSame(ReservationStatus::Cancelled, $this->world->reservation($booked->reservation)->status());

        $this->world->dispatcher->on(ReservationConfirmed::class, static fn (): never => throw new RuntimeException('A listener failed.'));
        $this->world->dispatcher->on(ReservationCancelled::class, static fn (): never => throw new RuntimeException('Another one too.'));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('A listener failed.');

        $this->world->bareBookings()->book('consultation', World::at('2027-03-03 11:00'), World::guest());
    }

    private function withDeposit(string $start = '2027-03-03 10:00'): GuestAppointment
    {
        return $this->world->bookings->book('coaching', World::at($start), World::guest());
    }

    private function paidDeposit(string $start): GuestAppointment
    {
        $held = $this->withDeposit($start);
        self::assertTrue($this->world->bookings->depositPaid($held->reservation));

        return $held;
    }

    private function sell(int $sessions = 2): void
    {
        $this->world->packages->sell('user-1', $sessions, World::dollars('60.00'));
    }

    private function package(): SessionPackage
    {
        return $this->world->packages->of('user-1')[0];
    }

    private function proposal(): TimeProposal
    {
        return $this->world->invitations->propose('consultation', [World::at('2027-03-03 10:00'), World::at('2027-03-03 11:00')], World::at('2027-03-02 10:00'), 60);
    }

    /**
     * Lets the holds run out, and tells the bundle as its listener does.
     */
    private function expire(): void
    {
        $this->world->clock->modify('+15 minutes');
        self::assertSame(1, $this->world->reservations->expireHolds());

        foreach ($this->world->guests->about('ada@example.org') as $guest) {
            $this->world->bookings->release($guest->reservation);
        }
    }

    private function reread(GuestAppointment $appointment): GuestAppointment
    {
        $this->world->entityManager->clear();

        return $this->world->bookings->get($appointment->reservation);
    }

    private function lastHold(): Reservation
    {
        $id = $this->world->entityManager->getConnection()->fetchOne('SELECT id FROM phil_reservation ORDER BY id DESC LIMIT 1');
        self::assertIsString($id);

        return $this->world->reservation($id);
    }

    /**
     * @param Closure(): mixed $work
     */
    private function assertGuestRefused(string $reason, Closure $work): void
    {
        try {
            $work();
        } catch (GuestRefused $guestRefused) {
            self::assertSame($reason, $guestRefused->reason, $guestRefused->getMessage());

            return;
        }

        self::fail('The request is refused.');
    }
}
