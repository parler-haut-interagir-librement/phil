<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Tests\Unit\Application;

use DateTimeZone;
use Phil\MembershipBundle\Application\Memberships;
use Phil\MembershipBundle\Application\Standing;
use Phil\MembershipBundle\Domain\Contract\MembershipRepository;
use Phil\MembershipBundle\Domain\Level\LevelCatalog;
use Phil\MembershipBundle\Domain\Membership\CardCheck;
use Phil\MembershipBundle\Domain\Membership\MembershipStatus;
use Phil\MembershipBundle\Domain\Membership\Quota;
use Phil\MembershipBundle\Domain\Membership\Source;
use Phil\MembershipBundle\Tests\Unit\Support\InMemoryMemberships;
use Phil\MembershipBundle\Tests\Unit\Support\Levels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Standing::class)]
#[CoversClass(CardCheck::class)]
final class StandingTest extends TestCase
{
    private InMemoryMemberships $repository;

    private Memberships $memberships;

    private Standing $standing;

    protected function setUp(): void
    {
        $this->repository = new InMemoryMemberships();
        $this->memberships = new Memberships($this->repository, Levels::catalog(), new DateTimeZone('America/Toronto'));
        $this->standing = new Standing($this->repository, Levels::catalog(), ['guest-tickets' => 0, 'bookings' => 3]);
    }

    public function testAMemberStandsByTheirBestMembership(): void
    {
        $this->memberships->grant('ada', 'individual', Source::manual(), Levels::at('2024-01-01'));
        $this->memberships->grant('ada', 'family', Source::subscription('sub-1'), Levels::at('2026-01-01'));

        self::assertSame(MembershipStatus::New, $this->standing->statusOf('ada', Levels::at('2024-06-01')));
        self::assertSame(MembershipStatus::Current, $this->standing->statusOf('ada', Levels::at('2026-06-01')));
        self::assertSame(MembershipStatus::Expired, $this->standing->statusOf('ada', Levels::at('2025-06-01')));
        self::assertNull($this->standing->statusOf('bob', Levels::at('2026-06-01')));
        self::assertTrue($this->standing->isMember('ada', Levels::at('2026-06-01')));
        self::assertFalse($this->standing->isMember('ada', Levels::at('2025-06-01')));
        self::assertFalse($this->standing->isMember('bob', Levels::at('2026-06-01')));
    }

    public function testAnAttachedMemberStandsAsTheMembership(): void
    {
        $family = $this->memberships->grant('ada', 'family', Source::manual(), Levels::at('2026-01-01'));
        $this->memberships->attach($family->id, 'bob', Levels::at('2026-01-02'));

        self::assertSame(MembershipStatus::New, $this->standing->statusOf('bob', Levels::at('2026-06-01')));
        self::assertTrue($this->standing->mayBuy('bob', 'family-picnic', Levels::at('2026-06-01')));
        self::assertSame(2, $this->standing->quota('bob', 'guest-tickets', Levels::at('2026-06-01'))->limit);
    }

    public function testTheRosterAtADate(): void
    {
        $family = $this->memberships->grant('ada', 'family', Source::manual(), Levels::at('2026-01-01'));
        $this->memberships->attach($family->id, 'bob', Levels::at('2026-01-02'));
        $this->memberships->grant('cy', 'individual', Source::manual(), Levels::at('2025-01-01'));

        self::assertSame(['ada', 'bob', 'cy'], $this->standing->roster(Levels::at('2026-01-15')));
        self::assertSame(['bob'], $this->standing->roster(Levels::at('2026-01-15'), 1, 1));
        self::assertSame(3, $this->standing->countMembers(Levels::at('2026-01-15')));
        self::assertSame(['cy'], $this->standing->roster(Levels::at('2025-06-01')));
    }

    public function testTheRosterReadsPagesOfFiveHundred(): void
    {
        $repository = $this->createMock(MembershipRepository::class);
        $repository->expects($this->once())->method('inGoodStandingAt')->with(Levels::at('2026-01-15'), 500, 0)->willReturn(['ada']);

        self::assertSame(['ada'], new Standing($repository, Levels::catalog())->roster(Levels::at('2026-01-15')));
    }

    public function testTheLargestQuotaAndItsProvenance(): void
    {
        $individual = $this->memberships->grant('ada', 'individual', Source::manual(), Levels::at('2026-01-01'));
        $family = $this->memberships->grant('ada', 'family', Source::manual(), Levels::at('2026-01-01'));
        $this->memberships->grant('ada', 'pass', Source::manual(), Levels::at('2026-01-01'));

        self::assertEquals(new Quota('guest-tickets', 2, 'family', $family->id), $this->standing->quota('ada', 'guest-tickets', Levels::at('2026-06-01')));
        self::assertEquals(new Quota('bookings', 3), $this->standing->quota('ada', 'bookings', Levels::at('2026-06-01')));
        self::assertEquals(new Quota('parking', 0), $this->standing->quota('ada', 'parking', Levels::at('2026-06-01')));

        $this->memberships->cancel($family->id, Levels::at('2026-03-01'));

        self::assertEquals(new Quota('guest-tickets', 1, 'individual', $individual->id), $this->standing->quota('ada', 'guest-tickets', Levels::at('2026-06-01')));
    }

    public function testAQuotaOfALevelBelowTheDefaultStillComesFromTheLevel(): void
    {
        $standing = new Standing($this->repository, Levels::catalog(), ['guest-tickets' => 5]);
        $membership = $this->memberships->grant('ada', 'individual', Source::manual(), Levels::at('2026-01-01'));

        self::assertEquals(new Quota('guest-tickets', 1, 'individual', $membership->id), $standing->quota('ada', 'guest-tickets', Levels::at('2026-06-01')));
        self::assertEquals(new Quota('guest-tickets', 5), $standing->quota('ada', 'guest-tickets', Levels::at('2028-06-01')));
    }

    public function testTheFirstOfEqualQuotasIsKept(): void
    {
        $first = $this->memberships->grant('ada', 'family', Source::manual(), Levels::at('2026-01-01'));
        $this->memberships->grant('ada', 'family', Source::purchase('A-1'), Levels::at('2026-01-01'));

        self::assertSame($first->id, $this->standing->quota('ada', 'guest-tickets', Levels::at('2026-06-01'))->membershipId);
    }

    public function testAQuotaOfAMembershipNoLongerConfiguredIsIgnored(): void
    {
        $this->memberships->grant('ada', 'family', Source::manual(), Levels::at('2026-01-01'));
        $standing = new Standing($this->repository, new LevelCatalog([Levels::individual()]));

        self::assertEquals(new Quota('guest-tickets', 0), $standing->quota('ada', 'guest-tickets', Levels::at('2026-06-01')));
    }

    public function testAProductALevelOpensIsForItsMembers(): void
    {
        $this->memberships->grant('ada', 'individual', Source::manual(), Levels::at('2026-01-01'));

        self::assertTrue($this->standing->mayBuy('anyone', 'poster', Levels::at('2026-06-01')));
        self::assertTrue($this->standing->mayBuy('ada', 'members-tee', Levels::at('2026-06-01')));
        self::assertFalse($this->standing->mayBuy('ada', 'family-picnic', Levels::at('2026-06-01')));
        self::assertFalse($this->standing->mayBuy('ada', 'members-tee', Levels::at('2028-06-01')));
        self::assertFalse($this->standing->mayBuy('bob', 'members-tee', Levels::at('2026-06-01')));
    }

    public function testACardTellsItsStatusAndNothingElse(): void
    {
        $membership = $this->memberships->grant('ada', 'individual', Source::manual(), Levels::at('2026-01-01'));

        self::assertEquals(new CardCheck(MembershipStatus::New, 'individual', Levels::at('2027-01-01')), $this->standing->checkCard($membership->cardCode, Levels::at('2026-06-01')));
        self::assertSame(MembershipStatus::Grace, $this->standing->checkCard($membership->cardCode, Levels::at('2027-01-15'))?->status);
        self::assertNull($this->standing->checkCard(str_repeat('0', 32), Levels::at('2026-06-01')));
        self::assertNull($this->standing->checkCard('not a code', Levels::at('2026-06-01')));
    }
}
