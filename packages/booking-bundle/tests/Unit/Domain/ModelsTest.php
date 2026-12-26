<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Domain;

use Closure;
use DateTimeImmutable;
use Phil\BookingBundle\Domain\DepositState;
use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\BookingBundle\Domain\Model\BookingLink;
use Phil\BookingBundle\Domain\Model\GuestAppointment;
use Phil\BookingBundle\Domain\Model\SessionPackage;
use Phil\BookingBundle\Domain\Model\TimeProposal;
use Phil\BookingBundle\Domain\ProposalStatus;
use Phil\BookingBundle\Domain\ValueObject\Deposit;
use Phil\BookingBundle\Tests\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(BookingLink::class)]
#[CoversClass(GuestAppointment::class)]
#[CoversClass(SessionPackage::class)]
#[CoversClass(TimeProposal::class)]
#[CoversClass(Deposit::class)]
final class ModelsTest extends TestCase
{
    private const string NOW = '2027-03-01 07:00';

    public function testALinkIsUsableUntilItExpires(): void
    {
        $now = World::at(self::NOW);
        $link = BookingLink::create('private', BookingLink::MAX_USES, $now->modify('+1 second'), $now);

        self::assertSame([10_000, 0, false], [$link->maxUses, $link->uses(), $link->isRevoked()]);
        self::assertTrue($link->isUsable($now));
        self::assertFalse($link->isUsable($now->modify('+1 second')));
        $link->revoke();
        self::assertTrue($link->isRevoked());
        self::assertFalse($link->isUsable($now));
    }

    public function testTheTimesOfAProposal(): void
    {
        $now = World::at(self::NOW);
        $first = $now->modify('+1 second');
        $starts = array_map(static fn (int $hour): DateTimeImmutable => $now->modify('+'.$hour.' hours'), range(1, 19));
        $proposal = TimeProposal::create('a', 30, [...array_reverse($starts), $first, $first], $first, $now);

        self::assertCount(20, $proposal->starts);
        self::assertSame([$first->getTimestamp(), $starts[0]->getTimestamp()], \array_slice($proposal->starts, 0, 2));
        self::assertTrue($proposal->proposes($first));
        self::assertFalse($proposal->proposes($now));
        self::assertTrue($proposal->isOpen($now));
        self::assertFalse($proposal->isOpen($first));

        $proposal->withdraw();
        self::assertSame(ProposalStatus::Withdrawn, $proposal->status());
        self::assertFalse($proposal->isOpen($now));
        $proposal->acceptedBy('r');
        $proposal->withdraw();
        self::assertSame([ProposalStatus::Accepted, 'r'], [$proposal->status(), $proposal->reservation()]);
    }

    public function testAnAppointmentIsPrepaidByAPackageOrADeposit(): void
    {
        $now = World::at(self::NOW);
        $appointment = GuestAppointment::of('r', 'a', World::guest(), $now, $now);
        self::assertSame([false, null, null, 1], [$appointment->isPrepaid(), $appointment->deposit(), $appointment->depositState(), $appointment->version()]);

        $appointment->settleDeposit(DepositState::Paid);
        self::assertNull($appointment->depositState());
        $appointment->paidBy('p');
        self::assertTrue($appointment->isPrepaid());
        $appointment->paidBy(null);
        $appointment->awaitDeposit(World::dollars('20.00'));
        self::assertTrue($appointment->isPrepaid());
        self::assertEquals([World::dollars('20.00'), DepositState::Awaited], [$appointment->deposit(), $appointment->depositState()]);
    }

    public function testAPackageAtItsBounds(): void
    {
        $now = World::at(self::NOW);
        $package = SessionPackage::sold(str_repeat('h', 255), 1_000, World::dollars('0.01'), $now, ['a', 'b', 'a'], $now->modify('+1 second'), str_repeat('r', 64));

        self::assertSame([['a', 'b'], 0], [$package->types, $package->claims()]);
        self::assertEquals(World::dollars('0.01'), $package->sessionValue());
        self::assertSame([true, false], [$package->covers('b'), $package->covers('c')]);
        self::assertSame([false, true], [$package->hasExpired($now), $package->hasExpired($now->modify('+1 second'))]);
        self::assertSame(1, SessionPackage::sold('h', 1, World::dollars('1.00'), $now)->sessions);
        self::assertTrue(SessionPackage::sold('h', 1, World::dollars('1.00'), $now)->covers('any'));
        self::assertFalse(SessionPackage::sold('h', 1, World::dollars('1.00'), $now)->hasExpired($now));
    }

    public function testADepositIsPaidAndRefundedOnce(): void
    {
        $deposit = new Deposit('r-1', 'a', World::dollars('20.00'), 'ada@example.org');

        self::assertSame(['booking-deposit-r-1', 'booking-deposit-refund-r-1'], [$deposit->paymentKey(), $deposit->refundKey()]);
    }

    /**
     * @return iterable<string, array{Closure(): object, string}>
     */
    public static function refused(): iterable
    {
        $now = World::at(self::NOW);
        $later = $now->modify('+1 day');
        $uses = 'A private link is good for 1 to 10000 bookings, not ';
        yield 'a link without a use' => [static fn (): BookingLink => BookingLink::create('a', 0, $later, $now), $uses.'0.'];
        yield 'a link of too many' => [static fn (): BookingLink => BookingLink::create('a', 10_001, $later, $now), $uses.'10001.'];
        yield 'a link expired' => [static fn (): BookingLink => BookingLink::create('a', 1, $now, $now), 'A private link expires after it is made.'];
        $times = 'A proposal has from 1 to 20 times.';
        yield 'no time' => [static fn (): TimeProposal => TimeProposal::create('a', 30, [], $later, $now), $times];
        yield 'too many times' => [static fn (): TimeProposal => TimeProposal::create('a', 30, array_map(static fn (int $hour): DateTimeImmutable => $now->modify('+'.$hour.' hours'), range(1, 21)), $later, $now), $times];
        $come = 'The times proposed and the expiry of a proposal are still to come.';
        yield 'a time past' => [static fn (): TimeProposal => TimeProposal::create('a', 30, [$later, $now], $later, $now), $come];
        yield 'an expiry past' => [static fn (): TimeProposal => TimeProposal::create('a', 30, [$later], $now, $now), $come];
        $holder = 'The holder of a package is an identifier of 1 to 255 bytes.';
        $dollar = World::dollars('1.00');
        yield 'no holder' => [static fn (): SessionPackage => SessionPackage::sold(' ', 1, $dollar, $now), $holder];
        yield 'a holder too long' => [static fn (): SessionPackage => SessionPackage::sold(str_repeat('h', 256), 1, $dollar, $now), $holder];
        yield 'no session' => [static fn (): SessionPackage => SessionPackage::sold('h', 0, $dollar, $now), 'A package has from 1 to 1000 sessions, not 0.'];
        yield 'too many sessions' => [static fn (): SessionPackage => SessionPackage::sold('h', 1_001, $dollar, $now), 'A package has from 1 to 1000 sessions, not 1001.'];
        yield 'a session worth nothing' => [static fn (): SessionPackage => SessionPackage::sold('h', 1, World::dollars('0.00'), $now), 'A prepaid session is worth more than zero, not 0.00.'];
        yield 'a package expired' => [static fn (): SessionPackage => SessionPackage::sold('h', 1, $dollar, $now, expiresAt: $now), 'A package expires after it is sold.'];
        $reference = 'The reference of a package has from 1 to 64 bytes.';
        yield 'an empty reference' => [static fn (): SessionPackage => SessionPackage::sold('h', 1, $dollar, $now, reference: ''), $reference];
        yield 'a reference too long' => [static fn (): SessionPackage => SessionPackage::sold('h', 1, $dollar, $now, reference: str_repeat('r', 65)), $reference];
    }

    /**
     * @param Closure(): object $make
     */
    #[DataProvider('refused')]
    public function testWhatIsRefused(Closure $make, string $message): void
    {
        $this->expectExceptionObject(InvalidDefinition::because($message));

        $make();
    }
}
