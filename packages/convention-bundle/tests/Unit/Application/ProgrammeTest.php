<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\ConventionBundle\Application\Programme;
use Phil\ConventionBundle\Application\SessionSeats;
use Phil\ConventionBundle\Application\TableSeats;
use Phil\ConventionBundle\Domain\Exception\ConflictReason;
use Phil\ConventionBundle\Domain\Exception\InvalidProgramme;
use Phil\ConventionBundle\Domain\Exception\ProgrammeConflict;
use Phil\ConventionBundle\Domain\Exception\UnknownItem;
use Phil\ConventionBundle\Domain\Role;
use Phil\ConventionBundle\Domain\ValueObject\Room;
use Phil\ConventionBundle\Domain\ValueObject\Session;
use Phil\ConventionBundle\Domain\ValueObject\SignUp;
use Phil\ConventionBundle\Domain\ValueObject\Slot;
use Phil\ConventionBundle\Infrastructure\Memory\InMemoryProgrammeStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Uid\Uuid;

#[CoversClass(Programme::class)]
#[CoversClass(SessionSeats::class)]
#[CoversClass(TableSeats::class)]
final class ProgrammeTest extends TestCase
{
    private InMemoryProgrammeStore $store;

    private MockClock $clock;

    private Programme $programme;

    private Room $hall;

    private Slot $morning;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryProgrammeStore();
        $this->clock = new MockClock('2027-04-01 12:00:00', 'America/Toronto');
        $this->programme = new Programme($this->store, $this->clock);
        $this->hall = $this->programme->addRoom('Grande salle', 4, 'venue-1');
        $this->morning = $this->slot('Samedi matin', '09:00', '13:00');
    }

    public function testRoomsAndSlotsAreKept(): void
    {
        self::assertTrue(Uuid::isValid($this->hall->id));
        self::assertSame('Grande salle', $this->hall->name);
        self::assertSame(4, $this->hall->tables);
        self::assertSame('venue-1', $this->hall->venue);
        self::assertSame($this->hall, $this->programme->room($this->hall->id));
        self::assertSame($this->morning, $this->programme->slot($this->morning->id));
        self::assertTrue(Uuid::isValid($this->morning->id));
        self::assertSame('Samedi matin', $this->morning->name);
        self::assertEquals(new DateTimeImmutable('2027-05-01 09:00', $this->clock->now()->getTimezone()), $this->morning->interval->start);
        self::assertNull($this->programme->addRoom('Bar', 1)->venue);
    }

    public function testASlotEndsAfterItStarts(): void
    {
        $this->expectException(InvalidProgramme::class);
        $this->expectExceptionMessageIsOrContains('A span ends after it starts');

        $this->slot('Vide', '09:00', '09:00');
    }

    public function testUnknownItems(): void
    {
        foreach ([
            'room' => fn (): Room => $this->programme->room('nope'),
            'slot' => fn (): Slot => $this->programme->slot('nope'),
            'session' => fn (): Session => $this->programme->session('nope'),
            'sign-up' => fn (): ?SignUp => $this->programme->withdraw('nope'),
        ] as $kind => $read) {
            try {
                $read();
                self::fail('An unknown '.$kind.' was found.');
            } catch (UnknownItem $unknown) {
                self::assertSame(\sprintf('The programme has no %s "nope".', $kind), $unknown->getMessage());
            }
        }
    }

    public function testASessionIsScheduled(): void
    {
        $session = $this->programme->schedule('Naheulbeuk', $this->morning->id, $this->hall->id, 2, 3, 5, 'fr');

        self::assertTrue(Uuid::isValid($session->id));
        self::assertSame('Naheulbeuk', $session->title);
        self::assertSame($this->morning->id, $session->slot);
        self::assertSame($this->hall->id, $session->room);
        self::assertSame(2, $session->tables);
        self::assertSame(3, $session->minSeats);
        self::assertSame(5, $session->maxSeats);
        self::assertSame('fr', $session->language);
        self::assertSame($session, $this->programme->session($session->id));
    }

    public function testTheDefaultsOfASession(): void
    {
        $session = $this->programme->schedule('Partie', $this->morning->id, $this->hall->id);

        self::assertSame([1, 1, 6, null], [$session->tables, $session->minSeats, $session->maxSeats, $session->language]);
    }

    public function testARoomHoldsItsTablesInEachSlot(): void
    {
        $first = $this->programme->schedule('A', $this->morning->id, $this->hall->id, 3);
        $this->programme->schedule('B', $this->morning->id, $this->hall->id, 1);

        try {
            $this->programme->schedule('C', $this->morning->id, $this->hall->id, 1);
            self::fail('A fifth table was found in a room of four.');
        } catch (ProgrammeConflict $programmeConflict) {
            self::assertSame(ConflictReason::RoomFull, $programmeConflict->reason);
            self::assertSame(\sprintf('The room "%s" has 0 table(s) free in that slot.', $this->hall->id), $programmeConflict->getMessage());
            self::assertCount(2, $programmeConflict->sessions);
            self::assertContains($first->id, $programmeConflict->sessions);
        }

        self::assertCount(2, $this->store->sessions());
    }

    public function testOverlappingSlotsShareTheTables(): void
    {
        $this->programme->schedule('A', $this->morning->id, $this->hall->id, 3);
        $late = $this->slot('Fin de matinée', '12:00', '14:00');
        $afternoon = $this->slot('Après-midi', '13:00', '17:00');

        try {
            $this->programme->schedule('B', $late->id, $this->hall->id, 2);
            self::fail('Overlapping slots did not share the tables.');
        } catch (ProgrammeConflict $programmeConflict) {
            self::assertStringContainsString('has 1 table(s) free', $programmeConflict->getMessage());
        }

        self::assertSame(4, $this->programme->schedule('C', $afternoon->id, $this->hall->id, 4)->tables);
        self::assertSame(1, $this->programme->schedule('D', $late->id, $this->programme->addRoom('Bar', 1)->id)->tables);
    }

    public function testASessionNeedsNoMoreTablesThanTheRoomHas(): void
    {
        $this->expectException(ProgrammeConflict::class);
        $this->expectExceptionMessageIsOrContains('has 4 table(s) free');

        $this->programme->schedule('A', $this->morning->id, $this->hall->id, 5);
    }

    public function testASessionNeedsItsSlotAndItsRoom(): void
    {
        try {
            $this->programme->schedule('A', 'nope', $this->hall->id);
            self::fail('A session was scheduled in no slot.');
        } catch (UnknownItem) {
        }

        $this->expectException(UnknownItem::class);

        $this->programme->schedule('A', $this->morning->id, 'nope');
    }

    public function testRoomsAndSlotsInUseStay(): void
    {
        $session = $this->programme->schedule('A', $this->morning->id, $this->hall->id);

        foreach ([fn () => $this->programme->removeRoom($this->hall->id), fn () => $this->programme->removeSlot($this->morning->id)] as $remove) {
            try {
                $remove();
                self::fail('A room or a slot in use was removed.');
            } catch (InvalidProgramme $invalid) {
                self::assertMatchesRegularExpression('/^A (room|slot) is removed once no session uses it\.$/', $invalid->getMessage());
            }
        }

        $this->programme->cancelSession($session->id);
        $this->programme->removeRoom($this->hall->id);
        $this->programme->removeSlot($this->morning->id);

        self::assertNull($this->store->room($this->hall->id));
        self::assertNull($this->store->slot($this->morning->id));

        $this->expectException(UnknownItem::class);

        $this->programme->removeRoom($this->hall->id);
    }

    public function testAnUnknownSlotIsNotRemoved(): void
    {
        $this->expectException(UnknownItem::class);

        $this->programme->removeSlot('nope');
    }

    public function testCancellingASessionForgetsItsSignUps(): void
    {
        $session = $this->programme->schedule('A', $this->morning->id, $this->hall->id);
        $this->programme->signUp($session->id, 'ana');
        $this->programme->cancelSession($session->id);

        self::assertNull($this->store->session($session->id));
        self::assertSame([], $this->store->signUpsOfPerson('ana'));

        $this->expectException(UnknownItem::class);

        $this->programme->cancelSession($session->id);
    }

    public function testPlayersFillTheTablesTogether(): void
    {
        $session = $this->programme->schedule('A', $this->morning->id, $this->hall->id, 2, 2, 3);
        $tables = [];

        foreach (['ana', 'ben', 'cy', 'dee', 'eve', 'fay'] as $person) {
            $this->clock->sleep(1);
            $tables[] = $this->programme->signUp($session->id, $person)->table;
        }

        self::assertSame([1, 2, 1, 2, 1, 2], $tables);

        $this->clock->sleep(1);
        $waiting = $this->programme->signUp($session->id, 'gus');

        self::assertNull($waiting->table);
        self::assertNull($waiting->asked);
        self::assertSame(Role::Player, $waiting->role);
        self::assertEquals($this->clock->now(), $waiting->signedAt);

        $seats = $this->programme->seats($session->id);

        self::assertSame($session, $seats->session);
        self::assertEquals([
            new TableSeats(1, null, ['ana', 'cy', 'eve'], 0, true),
            new TableSeats(2, null, ['ben', 'dee', 'fay'], 0, true),
        ], $seats->tables);
        self::assertSame([$waiting], $seats->waiting);
        self::assertSame(0, $seats->free());
    }

    public function testTheSeatsOfAnEmptySession(): void
    {
        $session = $this->programme->schedule('A', $this->morning->id, $this->hall->id, 2, 2, 4);
        $this->programme->signUp($session->id, 'ana', table: 2);
        $seats = $this->programme->seats($session->id);

        self::assertEquals([new TableSeats(1, null, [], 4, false), new TableSeats(2, null, ['ana'], 3, false)], $seats->tables);
        self::assertSame([], $seats->waiting);
        self::assertSame(7, $seats->free());

        $this->programme->signUp($session->id, 'ben', table: 2);

        self::assertTrue($this->programme->seats($session->id)->tables[1]->playable);
    }

    public function testATableOverFullAfterAChangeHasNoSeatLeft(): void
    {
        $session = $this->programme->schedule('A', $this->morning->id, $this->hall->id, 1, 1, 3);
        $this->programme->signUp($session->id, 'ana');
        $this->programme->signUp($session->id, 'ben');

        $this->store->saveSession(new Session($session->id, 'A', $session->slot, $session->room, 1, 1, 1));

        self::assertSame(0, $this->programme->seats($session->id)->tables[0]->free);
        self::assertNull($this->programme->signUp($session->id, 'cy')->table);
    }

    public function testAPlayerAsksForATable(): void
    {
        $session = $this->programme->schedule('A', $this->morning->id, $this->hall->id, 2, 1, 1);
        $first = $this->programme->signUp($session->id, 'ana', table: 2);

        self::assertSame(2, $first->table);
        self::assertSame(2, $first->asked);

        $second = $this->programme->signUp($session->id, 'ben', table: 2);

        self::assertNull($second->table);
        self::assertSame(2, $second->asked);
        self::assertSame(1, $this->programme->signUp($session->id, 'cy')->table);
    }

    public function testATableIsOneOfTheSession(): void
    {
        $session = $this->programme->schedule('A', $this->morning->id, $this->hall->id, 2);

        foreach ([0, 3] as $table) {
            try {
                $this->programme->signUp($session->id, 'ana', table: $table);
                self::fail('A table outside the session was taken.');
            } catch (InvalidProgramme $invalid) {
                self::assertSame('The session runs at tables 1 to 2.', $invalid->getMessage());
            }
        }

        self::assertSame([], $this->store->signUpsOf($session->id));
    }

    public function testGameMastersRunTheTables(): void
    {
        $session = $this->programme->schedule('A', $this->morning->id, $this->hall->id, 3, 1, 4);
        $second = $this->programme->signUp($session->id, 'mj-2', Role::GameMaster, 2);
        $first = $this->programme->signUp($session->id, 'mj-1', Role::GameMaster);
        $third = $this->programme->signUp($session->id, 'mj-3', Role::GameMaster);

        self::assertSame([2, 1, 3], [$second->table, $first->table, $third->table]);
        self::assertSame(Role::GameMaster, $first->role);

        $this->programme->signUp($session->id, 'ana');
        $seats = $this->programme->seats($session->id);

        self::assertEquals(new TableSeats(1, 'mj-1', ['ana'], 3, true), $seats->tables[0]);
        self::assertSame('mj-2', $seats->tables[1]->gameMaster);
        self::assertSame([], $seats->tables[1]->players);
        self::assertSame(4, $seats->tables[1]->free);

        try {
            $this->programme->signUp($session->id, 'mj-4', Role::GameMaster);
            self::fail('A fourth game master found a table.');
        } catch (ProgrammeConflict $programmeConflict) {
            self::assertSame(ConflictReason::NoGameMasterSeat, $programmeConflict->reason);
            self::assertSame([$session->id], $programmeConflict->sessions);
        }
    }

    public function testAGameMasterAsksForATable(): void
    {
        $session = $this->programme->schedule('A', $this->morning->id, $this->hall->id, 2);
        $this->programme->signUp($session->id, 'mj-1', Role::GameMaster, 1);

        $this->expectException(ProgrammeConflict::class);

        $this->programme->signUp($session->id, 'mj-2', Role::GameMaster, 1);
    }

    public function testAPersonSignsUpOnce(): void
    {
        $session = $this->programme->schedule('A', $this->morning->id, $this->hall->id, 1, 1, 1);
        $this->programme->signUp($session->id, 'ana');
        $this->programme->signUp($session->id, 'ben');

        foreach (['ana', 'ben'] as $person) {
            try {
                $this->programme->signUp($session->id, $person, Role::GameMaster);
                self::fail('A person signed up twice.');
            } catch (ProgrammeConflict $conflict) {
                self::assertSame(ConflictReason::AlreadySignedUp, $conflict->reason);
                self::assertSame([$session->id], $conflict->sessions);
            }
        }
    }

    public function testAPersonHoldsOneSeatAtATime(): void
    {
        $first = $this->programme->schedule('A', $this->morning->id, $this->hall->id);
        $overlapping = $this->programme->schedule('B', $this->slot('Midi', '12:00', '14:00')->id, $this->hall->id);
        $after = $this->programme->schedule('C', $this->slot('Après-midi', '13:00', '17:00')->id, $this->hall->id);
        $this->programme->signUp($first->id, 'ana', Role::GameMaster);

        try {
            $this->programme->signUp($overlapping->id, 'ana');
            self::fail('A person was seated twice at once.');
        } catch (ProgrammeConflict $programmeConflict) {
            self::assertSame(ConflictReason::PersonBusy, $programmeConflict->reason);
            self::assertSame([$first->id], $programmeConflict->sessions);
        }

        self::assertSame(1, $this->programme->signUp($after->id, 'ana')->table);
        self::assertSame(1, $this->programme->signUp($overlapping->id, 'ben')->table);
    }

    public function testAWaitingListDoesNotHoldAPerson(): void
    {
        $full = $this->programme->schedule('A', $this->morning->id, $this->hall->id, 1, 1, 1);
        $other = $this->programme->schedule('B', $this->morning->id, $this->hall->id);
        $this->programme->signUp($full->id, 'ana');
        $waiting = $this->programme->signUp($full->id, 'ben');

        self::assertNull($waiting->table);
        self::assertSame(1, $this->programme->signUp($other->id, 'ben')->table);
    }

    public function testAWithdrawnSeatGoesToTheWaitingList(): void
    {
        $session = $this->programme->schedule('A', $this->morning->id, $this->hall->id, 2, 1, 1);
        $ana = $this->programme->signUp($session->id, 'ana');
        $this->clock->sleep(1);
        $ben = $this->programme->signUp($session->id, 'ben');
        $this->clock->sleep(1);
        $cy = $this->programme->signUp($session->id, 'cy', table: 2);
        $this->clock->sleep(1);
        $dee = $this->programme->signUp($session->id, 'dee');
        $this->clock->sleep(1);
        $eve = $this->programme->signUp($session->id, 'eve', table: 1);

        self::assertSame([1, 2, null, null, null], [$ana->table, $ben->table, $cy->table, $dee->table, $eve->table]);

        $seated = $this->programme->withdraw($ana->id);

        self::assertNotNull($seated);
        self::assertSame($dee->id, $seated->id);
        self::assertSame(1, $seated->table);
        self::assertEquals($seated, $this->store->signUp($dee->id));
        self::assertNull($this->store->signUp($ana->id));

        $seated = $this->programme->withdraw($ben->id);

        self::assertNotNull($seated);
        self::assertSame($cy->id, $seated->id);
        self::assertSame(2, $seated->table);
        self::assertNull($this->programme->withdraw($eve->id));
        self::assertNull($this->programme->withdraw($seated->id));
        self::assertSame([$dee->id], array_map(static fn (SignUp $signUp): string => $signUp->id, $this->store->signUpsOf($session->id)));
    }

    public function testTheWaitingListSkipsWhoIsBusy(): void
    {
        $session = $this->programme->schedule('A', $this->morning->id, $this->hall->id, 1, 1, 1);
        $other = $this->programme->schedule('B', $this->morning->id, $this->hall->id);
        $ana = $this->programme->signUp($session->id, 'ana');
        $this->clock->sleep(1);
        $this->programme->signUp($session->id, 'ben');
        $this->clock->sleep(1);
        $cy = $this->programme->signUp($session->id, 'cy');
        $this->programme->signUp($other->id, 'ben');

        self::assertSame($cy->id, $this->programme->withdraw($ana->id)?->id);
    }

    public function testNobodyMayTakeTheSeat(): void
    {
        $session = $this->programme->schedule('A', $this->morning->id, $this->hall->id, 1, 1, 1);
        $other = $this->programme->schedule('B', $this->morning->id, $this->hall->id);
        $ana = $this->programme->signUp($session->id, 'ana');
        $this->programme->signUp($session->id, 'ben');
        $this->programme->signUp($other->id, 'ben');

        self::assertNull($this->programme->withdraw($ana->id));
    }

    public function testAGameMasterLeavesNoSeat(): void
    {
        $session = $this->programme->schedule('A', $this->morning->id, $this->hall->id, 1, 1, 1);
        $master = $this->programme->signUp($session->id, 'mj', Role::GameMaster);
        $this->programme->signUp($session->id, 'ana');
        $waiting = $this->programme->signUp($session->id, 'ben');

        self::assertNull($this->programme->withdraw($master->id));
        self::assertNull($this->store->signUp($waiting->id)?->table);
    }

    public function testAPersonsProgramme(): void
    {
        $afternoon = $this->programme->schedule('B', $this->slot('Après-midi', '13:00', '17:00')->id, $this->hall->id);
        $morning = $this->programme->schedule('A', $this->morning->id, $this->hall->id);
        $evening = $this->programme->schedule('C', $this->slot('Soir', '19:00', '23:00')->id, $this->hall->id);
        $b = $this->programme->signUp($afternoon->id, 'ana');
        $this->clock->sleep(1);
        $c = $this->programme->signUp($evening->id, 'ana', Role::GameMaster);
        $this->clock->sleep(1);
        $a = $this->programme->signUp($morning->id, 'ana');

        self::assertSame([$a, $b, $c], $this->programme->programmeOf('ana'));
        self::assertSame([], $this->programme->programmeOf('ben'));
    }

    public function testAFailedStepLeavesTheProgrammeAsItWas(): void
    {
        $session = $this->programme->schedule('A', $this->morning->id, $this->hall->id);
        $ana = $this->programme->signUp($session->id, 'ana');
        $this->store->removeSlot($this->morning->id);

        try {
            $this->programme->withdraw($ana->id);
            self::fail('The missing slot went unnoticed.');
        } catch (UnknownItem) {
        }

        self::assertEquals($ana, $this->store->signUp($ana->id));
    }

    private function slot(string $name, string $start, string $end): Slot
    {
        $zone = $this->clock->now()->getTimezone();

        return $this->programme->addSlot($name, new DateTimeImmutable('2027-05-01 '.$start, $zone), new DateTimeImmutable('2027-05-01 '.$end, $zone));
    }
}
