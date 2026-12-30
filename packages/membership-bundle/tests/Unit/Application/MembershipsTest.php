<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Tests\Unit\Application;

use DateTimeZone;
use Phil\MembershipBundle\Application\Memberships;
use Phil\MembershipBundle\Domain\Event\MembershipCancelled;
use Phil\MembershipBundle\Domain\Event\MembershipEvent;
use Phil\MembershipBundle\Domain\Event\MembershipExtended;
use Phil\MembershipBundle\Domain\Event\MembershipGranted;
use Phil\MembershipBundle\Domain\Exception\MembershipRefused;
use Phil\MembershipBundle\Domain\Membership\MembershipStatus;
use Phil\MembershipBundle\Domain\Membership\Source;
use Phil\MembershipBundle\Domain\Model\AttachedMember;
use Phil\MembershipBundle\Domain\Model\MembershipUse;
use Phil\MembershipBundle\Tests\Unit\Support\InMemoryMemberships;
use Phil\MembershipBundle\Tests\Unit\Support\Levels;
use Phil\MembershipBundle\Tests\Unit\Support\RecordingDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Memberships::class)]
#[CoversClass(MembershipEvent::class)]
#[CoversClass(MembershipExtended::class)]
final class MembershipsTest extends TestCase
{
    private InMemoryMemberships $repository;

    private RecordingDispatcher $dispatcher;

    private Memberships $memberships;

    protected function setUp(): void
    {
        $this->repository = new InMemoryMemberships();
        $this->dispatcher = new RecordingDispatcher();
        $this->memberships = new Memberships($this->repository, Levels::catalog(), new DateTimeZone('America/Toronto'), $this->dispatcher);
    }

    public function testAGrantRunsForTheLevelsTermInTheOrganizationsTimeZone(): void
    {
        $membership = $this->memberships->grant('ada', 'family', Source::manual(), Levels::at('2026-06-10 23:30')->setTimezone(new DateTimeZone('UTC')));

        self::assertSame('2027-01-01T00:00:00-05:00', $membership->endsAt()?->format(\DATE_ATOM));
        self::assertSame($membership, $this->repository->find($membership->id));
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $membership->cardCode);
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-/', $membership->id);
        self::assertCount(1, $this->dispatcher->events);
        $event = $this->dispatcher->events[0];
        self::assertInstanceOf(MembershipGranted::class, $event);
        self::assertSame([$membership->id, 'ada', 'family'], [$event->membershipId, $event->member, $event->level]);
        self::assertEquals(Levels::at('2026-06-10 23:30'), $event->occurredAt());
    }

    public function testAGrantMayEndWhenAsked(): void
    {
        $membership = $this->memberships->grant('ada', 'individual', Source::purchase('A-1'), Levels::at('2026-01-01'), Levels::at('2026-02-01'));

        self::assertEquals(Levels::at('2026-02-01'), $membership->endsAt());
    }

    public function testASecondMembershipKeepsTheMembersSeniority(): void
    {
        $this->memberships->grant('ada', 'individual', Source::manual(), Levels::at('2022-05-01'));
        $this->memberships->grant('ada', 'honorary', Source::manual('board'), Levels::at('2020-01-01'));
        $this->memberships->grant('bob', 'individual', Source::manual(), Levels::at('2010-01-01'));

        $third = $this->memberships->grant('ada', 'family', Source::subscription('sub-1'), Levels::at('2026-01-01'));

        self::assertEquals(Levels::at('2020-01-01'), $third->memberSince);
    }

    public function testAnUnknownLevelIsRefused(): void
    {
        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains('No membership level is known as "gold".');

        $this->memberships->grant('ada', 'gold', Source::manual(), Levels::at('2026-01-01'));
    }

    public function testRenewedItAddsAPeriod(): void
    {
        $membership = $this->memberships->grant('ada', 'individual', Source::manual(), Levels::at('2026-01-10'));
        $this->memberships->renew($membership->id, Levels::at('2026-12-20'));

        self::assertEquals(Levels::at('2028-01-10'), $membership->endsAt());
        $event = $this->dispatcher->events[1];
        self::assertInstanceOf(MembershipExtended::class, $event);
        self::assertEquals(Levels::at('2028-01-10'), $event->endsAt);
        self::assertSame('individual', $event->level);
    }

    public function testAnUnknownMembershipIsRefused(): void
    {
        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains('No membership is known as "gone".');

        $this->memberships->renew('gone', Levels::at('2026-01-01'));
    }

    public function testEachPaidPeriodOfASourceExtendsItsMembership(): void
    {
        $first = $this->memberships->extendFromSource(Source::subscription('sub-1'), 'ada', 'family', Levels::at('2026-02-01'), Levels::at('2026-01-01'));
        $second = $this->memberships->extendFromSource(Source::subscription('sub-1'), 'ada', 'family', Levels::at('2026-03-01'), Levels::at('2026-02-01'));

        self::assertSame($first, $second);
        self::assertEquals(Levels::at('2026-03-01'), $second->endsAt());
        self::assertSame([MembershipGranted::class, MembershipExtended::class], array_map(static fn (object $event): string => $event::class, $this->dispatcher->events));
    }

    public function testAPeriodCountedTwiceChangesNothing(): void
    {
        $this->memberships->extendFromSource(Source::subscription('sub-1'), 'ada', 'family', Levels::at('2026-02-01'), Levels::at('2026-01-01'));
        $again = $this->memberships->extendFromSource(Source::subscription('sub-1'), 'ada', 'family', Levels::at('2026-02-01'), Levels::at('2026-01-02'));
        $older = $this->memberships->extendFromSource(Source::subscription('sub-1'), 'ada', 'family', Levels::at('2026-01-20'), Levels::at('2026-01-03'));

        self::assertEquals(Levels::at('2026-02-01'), $again->endsAt());
        self::assertSame($again, $older);
        self::assertCount(1, $this->dispatcher->events);
    }

    public function testAChangeOfTierMovesTheLevelEvenOnTheSameEnd(): void
    {
        $membership = $this->memberships->extendFromSource(Source::subscription('sub-1'), 'ada', 'family', Levels::at('2026-02-01'), Levels::at('2026-01-01'));
        $this->memberships->extendFromSource(Source::subscription('sub-1'), 'ada', 'individual', Levels::at('2026-03-01'), Levels::at('2026-02-01'));

        self::assertSame('individual', $membership->level());
    }

    public function testASourceWhoseMembershipWasCancelledGrantsANewOne(): void
    {
        $first = $this->memberships->extendFromSource(Source::subscription('sub-1'), 'ada', 'family', Levels::at('2026-02-01'), Levels::at('2026-01-01'));
        $this->memberships->cancel($first->id, Levels::at('2026-01-15'));
        $second = $this->memberships->extendFromSource(Source::subscription('sub-1'), 'ada', 'family', Levels::at('2026-03-01'), Levels::at('2026-02-01'));

        self::assertNotSame($first, $second);
        self::assertSame(MembershipStatus::Current, $second->statusAt(Levels::at('2026-02-01')));
    }

    public function testAfterACancelledMembershipTheSourceExtendsTheLiveOne(): void
    {
        $first = $this->memberships->extendFromSource(Source::subscription('sub-1'), 'ada', 'family', Levels::at('2026-02-01'), Levels::at('2026-01-01'));
        $this->memberships->cancel($first->id, Levels::at('2026-01-15'));
        $second = $this->memberships->extendFromSource(Source::subscription('sub-1'), 'ada', 'family', Levels::at('2026-03-01'), Levels::at('2026-02-01'));
        $third = $this->memberships->extendFromSource(Source::subscription('sub-1'), 'ada', 'family', Levels::at('2026-04-01'), Levels::at('2026-03-01'));

        self::assertSame($second, $third);
        self::assertEquals(Levels::at('2026-04-01'), $third->endsAt());
        self::assertCount(2, $this->repository->fromSource(Source::subscription('sub-1')));
    }

    public function testALifetimeExtensionIsCountedEachTime(): void
    {
        $membership = $this->memberships->extendFromSource(Source::subscription('sub-1'), 'ada', 'family', Levels::at('2026-02-01'), Levels::at('2026-01-01'));
        $this->memberships->extendFromSource(Source::subscription('sub-1'), 'ada', 'family', null, Levels::at('2026-01-15'));

        self::assertNull($membership->endsAt());
        self::assertCount(2, $this->dispatcher->events);
    }

    public function testTheEndOfASourceCancelsItsMembershipOnly(): void
    {
        $paid = $this->memberships->extendFromSource(Source::subscription('sub-1'), 'ada', 'family', Levels::at('2026-02-01'), Levels::at('2026-01-01'));
        $honorary = $this->memberships->grant('ada', 'honorary', Source::manual('board'), Levels::at('2025-01-01'));
        $cancelled = $this->memberships->endFromSource(Source::subscription('sub-1'), Levels::at('2026-01-20'));

        self::assertSame([$paid], $cancelled);
        self::assertSame(MembershipStatus::Cancelled, $paid->statusAt(Levels::at('2026-01-20')));
        self::assertSame(MembershipStatus::New, $honorary->statusAt(Levels::at('2026-01-20')));
        $event = $this->dispatcher->events[2];
        self::assertInstanceOf(MembershipCancelled::class, $event);
        self::assertSame([$paid->id, 'ada', 'family'], [$event->membershipId, $event->member, $event->level]);
    }

    public function testTheEndOfASourceCancelsEachOfItsLiveMemberships(): void
    {
        $cancelled = $this->memberships->grant('ada', 'individual', Source::purchase('A-1'), Levels::at('2026-01-01'));
        $this->memberships->cancel($cancelled->id, Levels::at('2026-01-02'));
        $first = $this->memberships->grant('ada', 'individual', Source::purchase('A-1'), Levels::at('2026-01-03'));
        $second = $this->memberships->grant('bob', 'individual', Source::purchase('A-1'), Levels::at('2026-01-03'));

        self::assertSame([$first, $second], $this->memberships->endFromSource(Source::purchase('A-1'), Levels::at('2026-01-20')));
    }

    public function testTheEndOfASourceLeavesExpiredAndCancelledMembershipsAlone(): void
    {
        $expired = $this->memberships->extendFromSource(Source::subscription('sub-1'), 'ada', 'family', Levels::at('2026-02-01'), Levels::at('2026-01-01'));

        self::assertSame([], $this->memberships->endFromSource(Source::subscription('sub-1'), Levels::at('2026-06-01')));
        self::assertNull($expired->cancelledAt());

        $this->memberships->endFromSource(Source::subscription('sub-1'), Levels::at('2026-01-10'));

        self::assertSame([], $this->memberships->endFromSource(Source::subscription('sub-1'), Levels::at('2026-01-11')));
        self::assertCount(2, $this->dispatcher->events);
    }

    public function testCancelledByHand(): void
    {
        $membership = $this->memberships->grant('ada', 'individual', Source::manual(), Levels::at('2026-01-01'));
        $this->memberships->cancel($membership->id, Levels::at('2026-02-01'));

        self::assertEquals(Levels::at('2026-02-01'), $membership->cancelledAt());
        self::assertInstanceOf(MembershipCancelled::class, $this->dispatcher->events[1]);
    }

    public function testAFamilyAttachesItsMembers(): void
    {
        $membership = $this->memberships->grant('ada', 'family', Source::manual(), Levels::at('2026-01-01'));
        $attached = $this->memberships->attach($membership->id, 'bob', Levels::at('2026-01-02'));
        $this->memberships->attach($membership->id, 'cy', Levels::at('2026-01-03'));

        self::assertEquals(new AttachedMember($membership->id, 'bob', Levels::at('2026-01-02')), $attached);
        self::assertSame(['bob', 'cy'], array_map(static fn (AttachedMember $member): string => $member->member, $this->repository->attachedTo($membership->id)));

        $this->memberships->detach($membership->id, 'bob');
        $this->memberships->detach($membership->id, 'nobody');

        self::assertSame(['cy'], array_map(static fn (AttachedMember $member): string => $member->member, $this->repository->attachedTo($membership->id)));
    }

    public function testAFullFamilyAttachesNoMore(): void
    {
        $membership = $this->memberships->grant('ada', 'family', Source::manual(), Levels::at('2026-01-01'));
        $this->memberships->attach($membership->id, 'bob', Levels::at('2026-01-02'));
        $this->memberships->attach($membership->id, 'cy', Levels::at('2026-01-02'));

        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The membership %s already attaches its 2 members.', $membership->id));

        $this->memberships->attach($membership->id, 'dee', Levels::at('2026-01-02'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function attachedTwice(): iterable
    {
        yield 'the holder' => ['ada'];
        yield 'a member already attached' => ['bob'];
    }

    #[DataProvider('attachedTwice')]
    public function testAMemberIsAttachedOnce(string $member): void
    {
        $membership = $this->memberships->grant('ada', 'family', Source::manual(), Levels::at('2026-01-01'));
        $this->memberships->attach($membership->id, 'bob', Levels::at('2026-01-02'));

        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The member is already attached to the membership %s, or holds it.', $membership->id));

        $this->memberships->attach($membership->id, $member, Levels::at('2026-01-02'));
    }

    public function testALevelWithoutAttachedMembersAttachesNone(): void
    {
        $membership = $this->memberships->grant('ada', 'individual', Source::manual(), Levels::at('2026-01-01'));

        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains('The level "individual" attaches no other member to a membership.');

        $this->memberships->attach($membership->id, 'bob', Levels::at('2026-01-02'));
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
    public function testAnAttachedMemberIsNamed(string $member): void
    {
        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains('A member is named by a stable identifier of 1 to 255 characters.');

        $this->memberships->attach('any', $member, Levels::at('2026-01-02'));
    }

    public function testAUseAndItsBeneficiaryFitTheirColumns(): void
    {
        $membership = $this->memberships->grant('ada', 'pass', Source::manual(), Levels::at('2026-01-01'));
        $longest = "é\n".str_repeat('é', 253);
        $use = $this->memberships->recordUse($membership->id, $longest, $longest, Levels::at('2026-02-01'));
        self::assertSame([$longest, $longest], [$use->usage, $use->beneficiary]);

        foreach (['use' => [$longest.'é', 'bob'], 'beneficiary' => ['ticket-2', $longest.'é']] as $what => [$usage, $beneficiary]) {
            try {
                $this->memberships->recordUse($membership->id, $usage, $beneficiary, Levels::at('2026-02-01'));
                self::fail('The '.$what.' was accepted.');
            } catch (MembershipRefused $refused) {
                self::assertSame('The '.$what.' of a membership is named by at most 255 characters of valid UTF-8.', $refused->getMessage());
            }
        }

        self::assertSame(1, $membership->uses(), 'A use refused is not counted.');
    }

    public function testTheLongestAttachedMemberIsAccepted(): void
    {
        $membership = $this->memberships->grant('ada', 'family', Source::manual(), Levels::at('2026-01-01'));

        self::assertSame(255, \strlen($this->memberships->attach($membership->id, str_repeat('m', 255), Levels::at('2026-01-02'))->member));
    }

    public function testAUseIsRecordedAndReleased(): void
    {
        $membership = $this->memberships->grant('ada', 'pass', Source::manual(), Levels::at('2026-01-01'));
        $use = $this->memberships->recordUse($membership->id, 'ticket-1', 'friend', Levels::at('2026-02-01'), Levels::at('2026-03-01 19:00'), Levels::at('2026-03-01 22:00'));

        self::assertEquals(new MembershipUse($membership->id, 'ticket-1', 'friend', Levels::at('2026-02-01'), Levels::at('2026-03-01 19:00'), Levels::at('2026-03-01 22:00')), $use);
        self::assertSame(1, $membership->uses());
        self::assertSame([$use], $this->repository->usesOf($membership->id));

        $this->memberships->releaseUse($membership->id, 'ticket-1');
        $this->memberships->releaseUse($membership->id, 'never');

        self::assertSame(0, $membership->uses());
        self::assertSame([], $this->repository->usesOf($membership->id));
    }

    public function testReleasingAUseLeavesTheOthers(): void
    {
        $membership = $this->memberships->grant('ada', 'individual', Source::manual(), Levels::at('2026-01-01'));
        $kept = $this->memberships->recordUse($membership->id, 'ticket-1', 'ada', Levels::at('2026-02-01'));
        $this->memberships->recordUse($membership->id, 'ticket-2', 'ada', Levels::at('2026-02-01'));

        $this->memberships->releaseUse($membership->id, 'ticket-2');

        self::assertSame(1, $membership->uses());
        self::assertSame([$kept], $this->repository->usesOf($membership->id));
    }

    public function testAMembershipServesItsCountOfUses(): void
    {
        $membership = $this->memberships->grant('ada', 'pass', Source::manual(), Levels::at('2026-01-01'));
        $this->memberships->recordUse($membership->id, 'ticket-1', 'ada', Levels::at('2026-02-01'));
        $this->memberships->recordUse($membership->id, 'ticket-2', 'ada', Levels::at('2026-02-01'));

        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The membership %s has served its 2 uses.', $membership->id));

        $this->memberships->recordUse($membership->id, 'ticket-3', 'ada', Levels::at('2026-02-01'));
    }

    public function testAUseIsRecordedOnce(): void
    {
        $membership = $this->memberships->grant('ada', 'individual', Source::manual(), Levels::at('2026-01-01'));
        $this->memberships->recordUse($membership->id, 'ticket-1', 'ada', Levels::at('2026-02-01'));

        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The membership %s already serves the use "ticket-1".', $membership->id));

        $this->memberships->recordUse($membership->id, 'ticket-1', 'ada', Levels::at('2026-02-01'));
    }

    public function testWithoutParallelUseTwoUsesNeverOverlap(): void
    {
        $membership = $this->memberships->grant('ada', 'pass', Source::manual(), Levels::at('2026-01-01'));
        $this->memberships->recordUse($membership->id, 'show-1', 'ada', Levels::at('2026-02-01'), Levels::at('2026-03-01 19:00'), Levels::at('2026-03-01 22:00'));

        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The membership %s already serves another use over the same time.', $membership->id));

        $this->memberships->recordUse($membership->id, 'show-2', 'ada', Levels::at('2026-02-01'), Levels::at('2026-03-01 21:00'), Levels::at('2026-03-01 23:00'));
    }

    public function testWithoutParallelUseUsesFollowEachOther(): void
    {
        $membership = $this->memberships->grant('ada', 'pass', Source::manual(), Levels::at('2026-01-01'));
        $this->memberships->recordUse($membership->id, 'show-1', 'ada', Levels::at('2026-02-01'), Levels::at('2026-03-01 19:00'), Levels::at('2026-03-01 22:00'));
        $this->memberships->recordUse($membership->id, 'show-2', 'ada', Levels::at('2026-02-01'), Levels::at('2026-03-01 22:00'), Levels::at('2026-03-01 23:00'));

        self::assertSame(2, $membership->uses());
    }

    public function testWithParallelUseUsesMayOverlap(): void
    {
        $membership = $this->memberships->grant('ada', 'individual', Source::manual(), Levels::at('2026-01-01'));
        $this->memberships->recordUse($membership->id, 'show-1', 'ada', Levels::at('2026-02-01'), Levels::at('2026-03-01 19:00'), Levels::at('2026-03-01 22:00'));
        $this->memberships->recordUse($membership->id, 'show-2', 'ada', Levels::at('2026-02-01'), Levels::at('2026-03-01 19:00'), Levels::at('2026-03-01 22:00'));

        self::assertSame(2, $membership->uses());
    }

    public function testAUseWithoutSpanNeverOverlaps(): void
    {
        $membership = $this->memberships->grant('ada', 'pass', Source::manual(), Levels::at('2026-01-01'));
        $this->memberships->recordUse($membership->id, 'show-1', 'ada', Levels::at('2026-02-01'), Levels::at('2026-03-01 19:00'), Levels::at('2026-03-01 22:00'));
        $this->memberships->recordUse($membership->id, 'show-2', 'ada', Levels::at('2026-02-01'), Levels::at('2026-03-01 19:00'));

        self::assertSame(2, $membership->uses());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function backwardSpans(): iterable
    {
        yield 'empty' => ['2026-03-01 19:00'];
        yield 'backwards' => ['2026-03-01 18:00'];
    }

    #[DataProvider('backwardSpans')]
    public function testAUseEndsAfterItStarts(string $until): void
    {
        $membership = $this->memberships->grant('ada', 'individual', Source::manual(), Levels::at('2026-01-01'));

        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains('A membership ends after it starts.');

        $this->memberships->recordUse($membership->id, 'show-1', 'ada', Levels::at('2026-02-01'), Levels::at('2026-03-01 19:00'), Levels::at($until));
    }

    public function testAMembershipThatIsNotTransferableServesItsMembersOnly(): void
    {
        $family = $this->memberships->grant('ada', 'family', Source::manual(), Levels::at('2026-01-01'));
        $this->memberships->attach($family->id, 'bob', Levels::at('2026-01-01'));
        $this->memberships->recordUse($family->id, 'ticket-1', 'ada', Levels::at('2026-02-01'));
        $this->memberships->recordUse($family->id, 'ticket-2', 'bob', Levels::at('2026-02-01'));

        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains('A membership of the level "family" serves its holder and attached members only.');

        $this->memberships->recordUse($family->id, 'ticket-3', 'eve', Levels::at('2026-02-01'));
    }

    public function testAMembershipOutOfGoodStandingServesNoUse(): void
    {
        $membership = $this->memberships->grant('ada', 'individual', Source::manual(), Levels::at('2026-01-01'));

        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The membership %s is pending: it cannot serve a use.', $membership->id));

        $this->memberships->recordUse($membership->id, 'ticket-1', 'ada', Levels::at('2025-12-31'));
    }

    public function testWithoutDispatcherNothingIsDispatched(): void
    {
        $memberships = new Memberships($this->repository, Levels::catalog(), new DateTimeZone('UTC'));
        $membership = $memberships->grant('ada', 'individual', Source::manual(), Levels::at('2026-01-01'));
        $memberships->renew($membership->id, Levels::at('2026-06-01'));
        $memberships->cancel($membership->id, Levels::at('2026-07-01'));

        self::assertSame([], $this->dispatcher->events);
    }
}
