<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\MembershipBundle\Domain\Exception\MembershipRefused;
use Phil\MembershipBundle\Domain\Level\MembershipLevel;
use Phil\MembershipBundle\Domain\Membership\MembershipStatus;
use Phil\MembershipBundle\Domain\Membership\Source;
use Phil\MembershipBundle\Domain\Model\Membership;
use Phil\MembershipBundle\Domain\Model\MembershipUse;
use Phil\MembershipBundle\Tests\Unit\Support\Levels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Membership::class)]
#[CoversClass(MembershipUse::class)]
#[CoversClass(MembershipRefused::class)]
final class MembershipTest extends TestCase
{
    /**
     * @return iterable<string, array{string, MembershipStatus}>
     */
    public static function statuses(): iterable
    {
        yield 'before it starts' => ['2023-03-01 09:59', MembershipStatus::Pending];
        yield 'as it starts' => ['2023-03-01 10:00', MembershipStatus::New];
        yield 'just before its end' => ['2024-03-01 09:59', MembershipStatus::New];
        yield 'at its end' => ['2024-03-01 10:00', MembershipStatus::Grace];
        yield 'just before its grace ends' => ['2024-03-31 09:59', MembershipStatus::Grace];
        yield 'as its grace ends' => ['2024-03-31 10:00', MembershipStatus::Expired];
    }

    #[DataProvider('statuses')]
    public function testItsStatusIsComputedFromItsDates(string $at, MembershipStatus $status): void
    {
        self::assertSame($status, $this->joined()->statusAt(Levels::at($at)));
        self::assertSame($status->inGoodStanding(), $this->joined()->inGoodStandingAt(Levels::at($at)));
    }

    public function testAGrantKeepsWhatItWasGiven(): void
    {
        $membership = $this->joined();

        self::assertSame(['m-1', 'ada', 'individual', 'subscription', 'sub-1', str_repeat('c', 32), 0, 0], [$membership->id, $membership->member, $membership->level(), $membership->sourceKind->value, $membership->sourceReference, $membership->cardCode, $membership->uses(), $membership->renewals()]);
        self::assertEquals(Levels::at('2023-03-01 10:00'), $membership->memberSince);
        self::assertEquals(Levels::at('2023-03-01 10:00'), $membership->continuousSince());
        self::assertEquals(Levels::at('2024-03-01 10:00'), $membership->endsAt());
        self::assertEquals(Levels::at('2024-03-31 10:00'), $membership->graceEndsAt());
        self::assertNull($membership->cancelledAt());
        self::assertTrue($membership->source()->equals(Source::subscription('sub-1')));
    }

    public function testItsSeniorityStartsWithAnEarlierMembership(): void
    {
        $earlier = $this->grant(Levels::individual(), '2024-01-01', '2025-01-01', memberSince: Levels::at('2019-05-01'));
        $later = $this->grant(Levels::individual(), '2024-01-01', '2025-01-01', memberSince: Levels::at('2024-02-01'));
        $same = $this->grant(Levels::individual(), '2024-01-01', '2025-01-01', memberSince: Levels::at('2024-01-01'));

        self::assertEquals(Levels::at('2019-05-01'), $earlier->memberSince);
        self::assertSame(MembershipStatus::Current, $earlier->statusAt(Levels::at('2024-06-01')));
        self::assertEquals(Levels::at('2024-01-01'), $later->memberSince);
        self::assertSame(MembershipStatus::New, $later->statusAt(Levels::at('2024-06-01')));
        self::assertSame(MembershipStatus::New, $same->statusAt(Levels::at('2024-06-01')));
    }

    public function testALifetimeMembershipNeverExpires(): void
    {
        $membership = $this->grant(Levels::honorary(), '2024-01-01', null);

        self::assertNull($membership->endsAt());
        self::assertNull($membership->graceEndsAt());
        self::assertSame(MembershipStatus::New, $membership->statusAt(Levels::at('2090-01-01')));
    }

    public function testAGraceOfNoDaysExpiresAtTheEnd(): void
    {
        $membership = $this->grant(Levels::pass(), '2024-01-01', '2024-07-01');

        self::assertSame(MembershipStatus::Expired, $membership->statusAt(Levels::at('2024-07-01')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidMembers(): iterable
    {
        yield 'nobody' => [''];
        yield 'too long' => [str_repeat('m', 256)];
    }

    #[DataProvider('invalidMembers')]
    public function testAMemberIsNamed(string $member): void
    {
        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains('A member is named by a stable identifier of 1 to 255 characters.');

        Membership::grant('m', $member, Levels::individual(), Source::manual(), Levels::at('2024-01-01'), null, 'c');
    }

    public function testTheLongestMemberIsAccepted(): void
    {
        self::assertSame(255, \strlen(Membership::grant('m', str_repeat('m', 255), Levels::honorary(), Source::manual(), Levels::at('2024-01-01'), null, 'c')->member));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function endsBeforeStart(): iterable
    {
        yield 'at its start' => ['2024-01-01'];
        yield 'before its start' => ['2023-12-31'];
    }

    #[DataProvider('endsBeforeStart')]
    public function testAMembershipEndsAfterItStarts(string $end): void
    {
        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains('A membership ends after it starts.');

        $this->grant(Levels::individual(), '2024-01-01', $end);
    }

    public function testRenewedWithinItsGracePeriodItsRunGoesOn(): void
    {
        // A member since 2023, renewing in the grace period of their first year (CiviCRM's seniority).
        $membership = $this->manual();
        $membership->renew(Levels::individual(), Levels::at('2024-03-15 08:00'));

        self::assertEquals(Levels::at('2025-03-01 10:00'), $membership->endsAt());
        self::assertEquals(Levels::at('2025-03-31 10:00'), $membership->graceEndsAt());
        self::assertEquals(Levels::at('2023-03-01 10:00'), $membership->continuousSince());
        self::assertSame(1, $membership->renewals());
        self::assertSame(MembershipStatus::Current, $membership->statusAt(Levels::at('2024-03-15 08:00')));
    }

    public function testRenewedEarlyItEndsAPeriodAfterItsEnd(): void
    {
        $membership = $this->manual();
        $membership->renew(Levels::individual(), Levels::at('2023-12-01'));

        self::assertEquals(Levels::at('2025-03-01 10:00'), $membership->endsAt());
        self::assertSame(MembershipStatus::Current, $membership->statusAt(Levels::at('2023-12-01')));
    }

    public function testRenewedAfterItsGracePeriodANewRunStarts(): void
    {
        $membership = $this->manual();
        $membership->renew(Levels::individual(), Levels::at('2024-06-10 12:00'));

        self::assertEquals(Levels::at('2025-06-10 12:00'), $membership->endsAt());
        self::assertEquals(Levels::at('2024-06-10 12:00'), $membership->continuousSince());
        self::assertEquals(Levels::at('2023-03-01 10:00'), $membership->memberSince);
        self::assertSame(MembershipStatus::Current, $membership->statusAt(Levels::at('2024-06-10 12:00')));
        self::assertSame(MembershipStatus::Expired, $membership->statusAt(Levels::at('2024-06-01')), 'the gap stays a gap');
        self::assertSame(MembershipStatus::Expired, $membership->statusAt(Levels::at('2023-03-01 10:00')), 'the earlier run reads as expired from its first instant');
        self::assertSame(MembershipStatus::Pending, $membership->statusAt(Levels::at('2023-03-01 09:59')));
    }

    public function testTwoRenewalsKeepTheFirstDayAndTheLastRun(): void
    {
        $membership = $this->manual();
        $membership->renew(Levels::individual(), Levels::at('2024-03-15'));
        $membership->renew(Levels::individual(), Levels::at('2025-09-01 09:00'));

        self::assertEquals(Levels::at('2023-03-01 10:00'), $membership->memberSince);
        self::assertEquals(Levels::at('2025-09-01 09:00'), $membership->continuousSince());
        self::assertEquals(Levels::at('2026-09-01 09:00'), $membership->endsAt());
        self::assertSame(2, $membership->renewals());
    }

    public function testAPendingMembershipRenewsFromItsEnd(): void
    {
        $membership = $this->manual();
        $membership->renew(Levels::individual(), Levels::at('2023-01-01'));

        self::assertEquals(Levels::at('2025-03-01 10:00'), $membership->endsAt());
        self::assertSame(MembershipStatus::Pending, $membership->statusAt(Levels::at('2023-01-01')));
    }

    public function testAMembershipPaidByASubscriptionFollowsIt(): void
    {
        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains('The membership m-1 follows its subscription: it renews and ends with it.');

        $this->joined()->renew(Levels::individual(), Levels::at('2024-03-15'));
    }

    public function testALifetimeMembershipIsNotRenewed(): void
    {
        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains('The membership m-1 never ends: there is nothing to renew.');

        $this->grant(Levels::honorary(), '2024-01-01', null)->renew(Levels::honorary(), Levels::at('2025-01-01'));
    }

    public function testExtendedItMovesItsEndAndLevel(): void
    {
        $membership = $this->joined();
        $membership->extendTo(Levels::at('2024-06-01'), Levels::family(), Levels::at('2024-02-01'));

        self::assertSame('family', $membership->level());
        self::assertEquals(Levels::at('2024-06-01'), $membership->endsAt());
        self::assertEquals(Levels::at('2024-07-01'), $membership->graceEndsAt());

        $membership->extendTo(null, Levels::honorary(), Levels::at('2024-03-01'));

        self::assertNull($membership->endsAt());
        self::assertNull($membership->graceEndsAt());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function extendedBackwards(): iterable
    {
        yield 'to its current end' => ['2024-03-01 10:00', '2024-02-01'];
        yield 'before its current end' => ['2024-02-15', '2024-02-01'];
        yield 'lapsed, to now' => ['2024-06-10 12:00', '2024-06-10 12:00'];
    }

    #[DataProvider('extendedBackwards')]
    public function testAnExtensionEndsAfterTheNewPeriodStarts(string $end, string $at): void
    {
        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains('A membership ends after it starts.');

        $this->joined()->extendTo(Levels::at($end), Levels::individual(), Levels::at($at));
    }

    public function testACancelledMembershipIsNotExtended(): void
    {
        $membership = $this->joined();
        $membership->cancel(Levels::at('2023-06-01'));

        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains('The membership m-1 is cancelled: it cannot be extended.');

        $membership->extendTo(Levels::at('2025-01-01'), Levels::individual(), Levels::at('2023-07-01'));
    }

    public function testCancelledItStandsNoMore(): void
    {
        $membership = $this->joined();
        $membership->cancel(Levels::at('2023-06-01'));

        self::assertEquals(Levels::at('2023-06-01'), $membership->cancelledAt());
        self::assertSame(MembershipStatus::New, $membership->statusAt(Levels::at('2023-05-31 23:59')));
        self::assertSame(MembershipStatus::Cancelled, $membership->statusAt(Levels::at('2023-06-01')));
    }

    public function testItIsCancelledOnce(): void
    {
        $membership = $this->joined();
        $membership->cancel(Levels::at('2023-06-01'));

        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains('The membership m-1 is cancelled: it cannot be cancelled.');

        $membership->cancel(Levels::at('2023-07-01'));
    }

    public function testAnExpiredMembershipIsNotCancelled(): void
    {
        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains('The membership m-1 is expired: it cannot be cancelled.');

        $this->joined()->cancel(Levels::at('2025-01-01'));
    }

    public function testItsUsesAreCountedAndNeverBelowZero(): void
    {
        $membership = $this->joined();
        $membership->countUse(1);
        $membership->countUse(1);
        $membership->countUse(-1);

        self::assertSame(1, $membership->uses());

        $membership->countUse(-2);

        self::assertSame(0, $membership->uses());
    }

    public function testItIsRemindedOncePerEnd(): void
    {
        $membership = $this->manual();

        self::assertFalse($membership->remindedForCurrentEnd());

        $membership->markReminded();

        self::assertTrue($membership->remindedForCurrentEnd());

        $membership->renew(Levels::individual(), Levels::at('2024-02-01'));

        self::assertFalse($membership->remindedForCurrentEnd());

        $lifetime = $this->grant(Levels::honorary(), '2024-01-01', null);
        $lifetime->markReminded();

        self::assertFalse($lifetime->remindedForCurrentEnd());

        $membership->markReminded();
        $membership->extendTo(null, Levels::honorary(), Levels::at('2024-02-02'));

        self::assertFalse($membership->remindedForCurrentEnd(), 'reminded of an end it no longer has');
    }

    public function testAUseOverlapsAnotherOverTheSameTime(): void
    {
        $use = new MembershipUse('m-1', 'ticket-1', 'ada', Levels::at('2024-01-01'), Levels::at('2024-02-01 18:00'), Levels::at('2024-02-01 22:00'));
        $open = new MembershipUse('m-1', 'ticket-2', 'ada', Levels::at('2024-01-01'), Levels::at('2024-02-01 18:00'));

        self::assertTrue($use->overlaps(Levels::at('2024-02-01 21:00'), Levels::at('2024-02-01 23:00')));
        self::assertTrue($use->overlaps(Levels::at('2024-02-01 17:00'), Levels::at('2024-02-01 19:00')));
        self::assertFalse($use->overlaps(Levels::at('2024-02-01 22:00'), Levels::at('2024-02-01 23:00')));
        self::assertFalse($use->overlaps(Levels::at('2024-02-01 16:00'), Levels::at('2024-02-01 18:00')));
        self::assertFalse($open->overlaps(Levels::at('2024-02-01 16:00'), Levels::at('2024-02-01 23:00')));
        self::assertFalse(new MembershipUse('m-1', 't', 'ada', Levels::at('2024-01-01'), null, Levels::at('2024-02-01'))->overlaps(Levels::at('2024-01-01'), Levels::at('2024-03-01')));
    }

    private function joined(): Membership
    {
        return Membership::grant('m-1', 'ada', Levels::individual(), Source::subscription('sub-1'), Levels::at('2023-03-01 10:00'), Levels::at('2024-03-01 10:00'), str_repeat('c', 32));
    }

    private function manual(): Membership
    {
        return Membership::grant('m-1', 'ada', Levels::individual(), Source::manual(), Levels::at('2023-03-01 10:00'), Levels::at('2024-03-01 10:00'), str_repeat('c', 32));
    }

    private function grant(MembershipLevel $level, string $start, ?string $end, ?DateTimeImmutable $memberSince = null): Membership
    {
        return Membership::grant('m-1', 'ada', $level, Source::manual(), Levels::at($start), null === $end ? null : Levels::at($end), str_repeat('c', 32), $memberSince);
    }
}
