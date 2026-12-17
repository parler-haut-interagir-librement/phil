<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\ConventionBundle\Application\Programme;
use Phil\ConventionBundle\Domain\Exception\ProgrammeConflict;
use Phil\ConventionBundle\Domain\Exception\UnknownItem;
use Phil\ConventionBundle\Domain\Role;
use Phil\ConventionBundle\Infrastructure\Memory\InMemoryProgrammeStore;
use Phil\ConventionBundle\Tests\Unit\Fixture\RecordingLockStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Lock\LockFactory;

/**
 * The locks each change runs under, their order, and their release.
 */
#[CoversClass(Programme::class)]
final class ProgrammeLocksTest extends TestCase
{
    private RecordingLockStore $locks;

    private InMemoryProgrammeStore $store;

    private Programme $programme;

    private string $room;

    private string $session;

    #[Override]
    protected function setUp(): void
    {
        $this->locks = new RecordingLockStore();
        $this->programme = new Programme($this->store = new InMemoryProgrammeStore(), new MockClock('2027-04-01 12:00:00', 'UTC'), new LockFactory($this->locks));
        $this->room = $this->programme->addRoom('Salon', 2)->id;
        $slot = $this->programme->addSlot('Matin', new DateTimeImmutable('2027-05-01 09:00 UTC'), new DateTimeImmutable('2027-05-01 13:00 UTC'))->id;
        $this->session = $this->programme->schedule('Donjon', $slot, $this->room, maxSeats: 1)->id;
        $this->locks->log = [];
    }

    public function testASignUpRunsUnderTheSessionThenThePerson(): void
    {
        $this->programme->signUp($this->session, 'ana@example.org');

        $person = 'phil_convention.person.'.hash('sha256', 'ana@example.org');
        self::assertSame([
            'take phil_convention.session.'.$this->session,
            'keep phil_convention.session.'.$this->session.' 30s',
            'take '.$person,
            'keep '.$person.' 30s',
            'release '.$person,
            'release phil_convention.session.'.$this->session,
        ], $this->locks->log);
    }

    public function testAChangeWaitsForALockHeldElsewhere(): void
    {
        $this->locks->refusals['phil_convention.session.'.$this->session] = 1;

        $this->programme->cancelSession($this->session);

        self::assertSame([
            'refuse phil_convention.session.'.$this->session,
            'take phil_convention.session.'.$this->session,
            'keep phil_convention.session.'.$this->session.' 30s',
            'release phil_convention.session.'.$this->session,
        ], $this->locks->log);
    }

    public function testSchedulingRunsUnderTheRoomThenTheSlotAndRemovingARoomUnderTheRoom(): void
    {
        $slot = $this->programme->addSlot('Soir', new DateTimeImmutable('2027-05-01 19:00 UTC'), new DateTimeImmutable('2027-05-01 23:00 UTC'))->id;
        $room = $this->programme->addRoom('Bar', 1)->id;
        $this->locks->log = [];

        $this->programme->schedule('Partie', $slot, $this->room);
        $this->programme->removeRoom($room);

        self::assertSame([
            'take phil_convention.room.'.$this->room,
            'keep phil_convention.room.'.$this->room.' 30s',
            'take phil_convention.slot.'.$slot,
            'keep phil_convention.slot.'.$slot.' 30s',
            'release phil_convention.slot.'.$slot,
            'release phil_convention.room.'.$this->room,
            'take phil_convention.room.'.$room,
            'keep phil_convention.room.'.$room.' 30s',
            'release phil_convention.room.'.$room,
        ], $this->locks->log);
    }

    public function testRemovingASlotRunsUnderTheSlot(): void
    {
        $slot = $this->programme->addSlot('Soir', new DateTimeImmutable('2027-05-01 19:00 UTC'), new DateTimeImmutable('2027-05-01 23:00 UTC'))->id;
        $this->locks->log = [];

        $this->programme->removeSlot($slot);

        self::assertSame([
            'take phil_convention.slot.'.$slot,
            'keep phil_convention.slot.'.$slot.' 30s',
            'release phil_convention.slot.'.$slot,
        ], $this->locks->log);
        self::assertNull($this->store->slot($slot));
    }

    public function testACancellationRunsUnderTheSession(): void
    {
        $this->programme->cancelSession($this->session);

        self::assertSame([
            'take phil_convention.session.'.$this->session,
            'keep phil_convention.session.'.$this->session.' 30s',
            'release phil_convention.session.'.$this->session,
        ], $this->locks->log);
    }

    public function testAWithdrawalTakesTheLockOfWhoItSeats(): void
    {
        $leaving = $this->programme->signUp($this->session, 'ana')->id;
        $this->programme->signUp($this->session, 'ben');
        $this->locks->log = [];

        self::assertSame('ben', $this->programme->withdraw($leaving)?->person);

        $ben = 'phil_convention.person.'.hash('sha256', 'ben');
        self::assertSame([
            'take phil_convention.session.'.$this->session,
            'keep phil_convention.session.'.$this->session.' 30s',
            'take '.$ben,
            'keep '.$ben.' 30s',
            'release '.$ben,
            'release phil_convention.session.'.$this->session,
        ], $this->locks->log);
    }

    public function testAWithdrawalFindsTheSignUpGoneOnceItHoldsTheLock(): void
    {
        $leaving = $this->programme->signUp($this->session, 'ana')->id;
        $this->locks->whenTaken['phil_convention.session.'.$this->session] = fn () => $this->store->removeSignUp($leaving);

        $this->expectException(UnknownItem::class);

        $this->programme->withdraw($leaving);
    }

    public function testAWithdrawalOfNoKnownSignUpTakesNoLock(): void
    {
        try {
            $this->programme->withdraw('nobody');
            self::fail('The sign-up is unknown.');
        } catch (UnknownItem) {
            self::assertSame([], $this->locks->log);
        }
    }

    public function testTheLocksAreReleasedWhenTheChangeFails(): void
    {
        $this->programme->signUp($this->session, 'ana', Role::GameMaster, table: 1);

        try {
            $this->programme->signUp($this->session, 'ana');
            self::fail('Ana is already signed up.');
        } catch (ProgrammeConflict) {
            self::assertSame('release phil_convention.session.'.$this->session, $this->locks->log[\count($this->locks->log) - 1]);
            self::assertCount(12, $this->locks->log);
        }
    }
}
