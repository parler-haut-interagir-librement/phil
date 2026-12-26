<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Application;

use Closure;
use DateTimeImmutable;
use Phil\BookingBundle\Application\Exception\AppointmentRefused;
use Phil\BookingBundle\Application\Exception\GuestRefused;
use Phil\BookingBundle\Application\Invitations;
use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\BookingBundle\Domain\Model\BookingLink;
use Phil\BookingBundle\Domain\Model\TimeProposal;
use Phil\BookingBundle\Domain\ProposalStatus;
use Phil\BookingBundle\Tests\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Invitations::class)]
#[CoversClass(BookingLink::class)]
#[CoversClass(TimeProposal::class)]
final class InvitationsTest extends TestCase
{
    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testALinkIsKeptAndRevoked(): void
    {
        $link = $this->world->invitations->link('private', World::at('2027-03-10 00:00'), 3);
        $this->world->entityManager->clear();
        $read = $this->world->links->get($link->id);

        self::assertInstanceOf(BookingLink::class, $read);
        self::assertSame(['private', 3, 0, false], [$read->type, $read->maxUses, $read->uses(), $read->isRevoked()]);
        self::assertEquals([World::at('2027-03-10 00:00'), $this->world->clock->now()], [$read->expiresAt, $read->createdAt]);
        self::assertSame(1, $this->world->invitations->link('private', World::at('2027-03-10 00:00'))->maxUses);

        self::assertSame($read, $this->world->invitations->revoke($link->id));
        $this->world->entityManager->clear();
        self::assertTrue($this->world->links->get($link->id)?->isRevoked());
    }

    public function testALinkIsUsableUntilItsExpiry(): void
    {
        $link = BookingLink::create('private', 1, World::at('2027-03-10 00:00'), World::at('2027-03-01 07:00'));

        self::assertTrue($link->isUsable(World::at('2027-03-09 23:59:59')));
        self::assertFalse($link->isUsable(World::at('2027-03-10 00:00')));
        $link->revoke();
        self::assertFalse($link->isUsable(World::at('2027-03-09 23:59:59')));
    }

    public function testALinkIsForATypeWithAPage(): void
    {
        $this->expectException(AppointmentRefused::class);

        $this->world->invitations->link('other', World::at('2027-03-10 00:00'));
    }

    public function testALinkIsGoodForOneToTenThousandBookings(): void
    {
        $now = World::at('2027-03-01 07:00');
        $later = World::at('2027-03-01 07:01');

        self::assertSame([1, 10_000], [BookingLink::create('a', 1, $later, $now)->maxUses, BookingLink::create('a', 10_000, $later, $now)->maxUses]);
        $this->assertInvalid('A private link is good for 1 to 10000 bookings, not 0.', static fn (): BookingLink => BookingLink::create('a', 0, $later, $now));
        $this->assertInvalid('A private link is good for 1 to 10000 bookings, not 10001.', static fn (): BookingLink => BookingLink::create('a', 10_001, $later, $now));
        $this->assertInvalid('A private link expires after it is made.', static fn (): BookingLink => BookingLink::create('a', 1, $now, $now));
    }

    public function testAnUnknownLinkOrProposalIsNotClosed(): void
    {
        try {
            $this->world->invitations->revoke('unknown');
            self::fail('No link has the identifier.');
        } catch (GuestRefused $guestRefused) {
            self::assertSame('link', $guestRefused->reason);
        }

        try {
            $this->world->invitations->withdraw('unknown');
            self::fail('No proposal has the identifier.');
        } catch (GuestRefused $guestRefused) {
            self::assertSame('proposal', $guestRefused->reason);
        }
    }

    public function testTheTimesProposedAreKeptInOrderOnce(): void
    {
        $ten = World::at('2027-03-03 10:00');
        $eleven = World::at('2027-03-03 11:00');
        $proposal = $this->world->invitations->propose('consultation', [$eleven, $ten, $eleven], World::at('2027-03-02 10:00'));
        $this->world->entityManager->clear();
        $read = $this->world->proposals->get($proposal->id);

        self::assertInstanceOf(TimeProposal::class, $read);
        self::assertSame(['consultation', 30, [$ten->getTimestamp(), $eleven->getTimestamp()], ProposalStatus::Open, null], [$read->type, $read->minutes, $read->starts, $read->status(), $read->reservation()]);
        self::assertEquals([World::at('2027-03-02 10:00'), $this->world->clock->now()], [$read->expiresAt, $read->createdAt]);
        self::assertTrue($read->isOpen(World::at('2027-03-02 09:59:59')));
        self::assertFalse($read->isOpen(World::at('2027-03-02 10:00')));
        self::assertTrue($read->proposes($ten));
        self::assertFalse($read->proposes(World::at('2027-03-03 10:30')));
    }

    public function testOneToTwentyTimesToComeAreProposed(): void
    {
        $now = World::at('2027-03-01 07:00');
        $later = World::at('2027-03-01 07:00:01');
        $starts = array_map(static fn (int $hour): DateTimeImmutable => $now->modify('+'.$hour.' hours'), range(1, 21));

        self::assertCount(20, TimeProposal::create('a', 30, \array_slice($starts, 0, 20), $later, $now)->starts);
        self::assertCount(1, TimeProposal::create('a', 30, [$later], $later, $now)->starts);
        $this->assertInvalid('A proposal has from 1 to 20 times.', static fn (): TimeProposal => TimeProposal::create('a', 30, $starts, $later, $now));
        $this->assertInvalid('A proposal has from 1 to 20 times.', static fn (): TimeProposal => TimeProposal::create('a', 30, [], $later, $now));
        $this->assertInvalid('The times proposed and the expiry of a proposal are still to come.', static fn (): TimeProposal => TimeProposal::create('a', 30, [$later, $now], $later, $now));
        $this->assertInvalid('The times proposed and the expiry of a proposal are still to come.', static fn (): TimeProposal => TimeProposal::create('a', 30, [$later], $now, $now));
    }

    public function testATimeThatCannotBeBookedIsNotProposed(): void
    {
        $this->world->bookings->book('consultation', World::at('2027-03-03 11:00'), World::guest());

        try {
            $this->world->invitations->propose('consultation', [World::at('2027-03-03 10:30'), World::at('2027-03-03 11:00')], World::at('2027-03-02 10:00'));
            self::fail('One time is taken.');
        } catch (GuestRefused $guestRefused) {
            self::assertSame('start', $guestRefused->reason);
            self::assertSame(0, $this->world->count(TimeProposal::TABLE));
        }

        // Half an hour fits before the next appointment, an hour does not.
        self::assertSame(30, $this->world->invitations->propose('consultation', [World::at('2027-03-03 13:00')], World::at('2027-03-02 10:00'))->minutes);
        $this->world->bookings->book('consultation', World::at('2027-03-03 13:30'), World::guest());
        $this->expectException(GuestRefused::class);
        $this->world->invitations->propose('consultation', [World::at('2027-03-03 13:00')], World::at('2027-03-02 10:00'), 60);
    }

    public function testAProposalIsWithdrawnUnlessItWasAnswered(): void
    {
        $open = $this->world->invitations->propose('consultation', [World::at('2027-03-03 10:00')], World::at('2027-03-02 10:00'));
        $answered = $this->world->invitations->propose('consultation', [World::at('2027-03-03 11:00')], World::at('2027-03-02 10:00'));
        $this->world->bookings->accept($answered->id, World::at('2027-03-03 11:00'), World::guest());

        self::assertSame(ProposalStatus::Withdrawn, $this->world->invitations->withdraw($open->id)->status());
        self::assertSame(ProposalStatus::Accepted, $this->world->invitations->withdraw($answered->id)->status());
        $this->world->entityManager->clear();
        self::assertFalse($this->world->proposals->get($open->id)?->isOpen($this->world->clock->now()));
    }

    public function testOnlyTheTimesStillFreeAndToComeAreOffered(): void
    {
        $starts = [World::at('2027-03-02 09:00'), World::at('2027-03-02 10:00'), World::at('2027-03-02 11:00'), World::at('2027-03-02 12:00')];
        $proposal = $this->world->invitations->propose('consultation', $starts, World::at('2027-03-05 10:00'), 60);
        $this->world->bookings->book('consultation', World::at('2027-03-02 11:30'), World::guest());
        self::assertEquals([$starts[0], $starts[1], $starts[3]], $this->world->invitations->free($proposal));

        $this->world->travel('2027-03-02 10:00');
        self::assertEquals([$starts[3]], $this->world->invitations->free($proposal));
    }

    public function testALinkIsUsableUntilItsLastUse(): void
    {
        $now = $this->world->clock->now();
        $link = $this->world->invitations->link('private', World::at('2027-03-10 00:00'), 2);
        self::assertTrue($this->world->links->take($link->id, $now));
        self::assertTrue($link->isUsable($now));
        self::assertTrue($this->world->links->take($link->id, $now));
        self::assertFalse($link->isUsable($now));
    }

    /**
     * @param Closure(): mixed $work
     */
    private function assertInvalid(string $message, Closure $work): void
    {
        try {
            $work();
            self::fail('The definition is refused.');
        } catch (InvalidDefinition $invalidDefinition) {
            self::assertSame($message, $invalidDefinition->getMessage());
        }
    }
}
