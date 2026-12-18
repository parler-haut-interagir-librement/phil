<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\ConventionBundle\Domain\Exception\ConflictReason;
use Phil\ConventionBundle\Domain\Exception\ConventionException;
use Phil\ConventionBundle\Domain\Exception\InvalidProgramme;
use Phil\ConventionBundle\Domain\Exception\ProgrammeConflict;
use Phil\ConventionBundle\Domain\Exception\UnknownItem;
use Phil\ConventionBundle\Domain\Role;
use Phil\ConventionBundle\Domain\ValueObject\Room;
use Phil\ConventionBundle\Domain\ValueObject\Session;
use Phil\ConventionBundle\Domain\ValueObject\SignUp;
use Phil\ConventionBundle\Domain\ValueObject\Slot;
use Phil\ConventionBundle\Domain\ValueObject\Text;
use Phil\Reservation\Interval;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Room::class)]
#[CoversClass(Slot::class)]
#[CoversClass(Session::class)]
#[CoversClass(SignUp::class)]
#[CoversClass(Text::class)]
#[CoversClass(InvalidProgramme::class)]
#[CoversClass(UnknownItem::class)]
#[CoversClass(ProgrammeConflict::class)]
final class ModelsTest extends TestCase
{
    public function testARoomKeepsWhatItIsGiven(): void
    {
        $room = new Room('r1', '  Salle Rivière  ', 12, 'v1');

        self::assertSame('r1', $room->id);
        self::assertSame('Salle Rivière', $room->name);
        self::assertSame(12, $room->tables);
        self::assertSame('v1', $room->venue);
        self::assertNull(new Room('r2', 'Hall', 1)->venue);
        self::assertSame(500, new Room('r3', 'Hall', 500)->tables);
    }

    #[TestWith([0])]
    #[TestWith([-1])]
    #[TestWith([501])]
    public function testARoomHoldsOneToFiveHundredTables(int $tables): void
    {
        $this->expectException(InvalidProgramme::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('A room holds 1 to 500 tables, not %d.', $tables));

        new Room('r1', 'Hall', $tables);
    }

    #[TestWith([''])]
    #[TestWith(['   '])]
    public function testANameIsNotEmpty(string $name): void
    {
        $this->expectException(InvalidProgramme::class);
        $this->expectExceptionMessageIsOrContains('The name of a room is 1 to 200 characters long.');

        new Room('r1', $name, 1);
    }

    public function testANameCountsCharacters(): void
    {
        self::assertSame(200, mb_strlen(new Room('r1', str_repeat('é', 200), 1)->name));

        $this->expectException(InvalidProgramme::class);

        new Room('r1', str_repeat('é', 201), 1);
    }

    public function testAnIdentifierIsOneToThirtySixBytes(): void
    {
        self::assertSame(str_repeat('a', 36), new Room(str_repeat('a', 36), 'Hall', 1)->id);

        try {
            new Room(str_repeat('a', 37), 'Hall', 1);
            self::fail('A long identifier was taken.');
        } catch (InvalidProgramme $invalidProgramme) {
            self::assertSame('The identifier of a room is 1 to 36 bytes long.', $invalidProgramme->getMessage());
        }

        try {
            new Room('r1', 'Hall', 1, '');
            self::fail('An empty venue was taken.');
        } catch (InvalidProgramme $invalidProgramme) {
            self::assertSame('The identifier of a venue is 1 to 36 bytes long.', $invalidProgramme->getMessage());
        }

        $this->expectException(InvalidProgramme::class);

        new Room('', 'Hall', 1);
    }

    public function testASlot(): void
    {
        $interval = new Interval(new DateTimeImmutable('2027-05-01 09:00'), new DateTimeImmutable('2027-05-01 13:00'));
        $slot = new Slot('s1', ' Samedi matin ', $interval);

        self::assertSame('s1', $slot->id);
        self::assertSame('Samedi matin', $slot->name);
        self::assertSame($interval, $slot->interval);

        $this->expectExceptionMessageIsOrContains('The name of a slot is 1 to 200 characters long.');

        new Slot('s1', '', $interval);
    }

    public function testASession(): void
    {
        $session = new Session('g1', ' Donjon de Naheulbeuk ', 's1', 'r1', 3, 3, 5, 'fr-CA');

        self::assertSame('g1', $session->id);
        self::assertSame('Donjon de Naheulbeuk', $session->title);
        self::assertSame('s1', $session->slot);
        self::assertSame('r1', $session->room);
        self::assertSame(3, $session->tables);
        self::assertSame(3, $session->minSeats);
        self::assertSame(5, $session->maxSeats);
        self::assertSame('fr-CA', $session->language);
        self::assertNull($session->calendarEvent);
        self::assertSame(15, $session->seats());
    }

    public function testASessionHasDefaults(): void
    {
        $session = new Session('g1', 'Partie', 's1', 'r1');

        self::assertSame(1, $session->tables);
        self::assertSame(1, $session->minSeats);
        self::assertSame(6, $session->maxSeats);
        self::assertNull($session->language);
    }

    public function testASessionIsPublished(): void
    {
        $session = new Session('g1', 'Partie', 's1', 'r1', 2, 2, 4, 'en');
        $published = $session->publishedAs('e1');

        self::assertSame('e1', $published->calendarEvent);
        self::assertNull($session->calendarEvent);
        self::assertEquals(new Session('g1', 'Partie', 's1', 'r1', 2, 2, 4, 'en', 'e1'), $published);
        self::assertNull($published->publishedAs(null)->calendarEvent);
    }

    #[TestWith([0, 1, 6, 'A session runs at 1 to 500 tables, not 0.'])]
    #[TestWith([501, 1, 6, 'A session runs at 1 to 500 tables, not 501.'])]
    #[TestWith([1, 0, 6, 'A table takes at least one player, at most 100, and no fewer than its minimum: 0 to 6 is refused.'])]
    #[TestWith([1, 4, 3, 'A table takes at least one player, at most 100, and no fewer than its minimum: 4 to 3 is refused.'])]
    #[TestWith([1, 1, 101, 'A table takes at least one player, at most 100, and no fewer than its minimum: 1 to 101 is refused.'])]
    public function testASessionHasTablesAndSeats(int $tables, int $min, int $max, string $message): void
    {
        $this->expectException(InvalidProgramme::class);
        $this->expectExceptionMessageIsOrContains($message);

        new Session('g1', 'Partie', 's1', 'r1', $tables, $min, $max);
    }

    public function testTheLimitsOfASession(): void
    {
        $session = new Session('g1', 'Partie', 's1', 'r1', 500, 100, 100);

        self::assertSame(50_000, $session->seats());
        self::assertSame(4, new Session('g1', 'Partie', 's1', 'r1', 1, 4, 4)->seats());
    }

    #[TestWith(['fr'])]
    #[TestWith(['FR'])]
    #[TestWith(['fil'])]
    #[TestWith(['en-CA'])]
    #[TestWith(['zh-Hant-TW'])]
    #[TestWith(['sl-rozaj-biske-1994'])]
    public function testALanguageIsATag(string $language): void
    {
        self::assertSame($language, new Session('g1', 'Partie', 's1', 'r1', language: $language)->language);
    }

    #[TestWith([''])]
    #[TestWith(['f'])]
    #[TestWith(['fren'])]
    #[TestWith(['fr-'])]
    #[TestWith(['fr-C'])]
    #[TestWith(['fr-CAAAAAAAA'])]
    #[TestWith(['fr_CA'])]
    #[TestWith(['fr-CA-x-y-z'])]
    #[TestWith(["fr\n"])]
    #[TestWith([' fr'])]
    public function testALanguageIsNotAnythingElse(string $language): void
    {
        $this->expectException(InvalidProgramme::class);
        $this->expectExceptionMessageIsOrContains('The language of a session is a BCP 47 tag, such as "fr" or "en-CA".');

        new Session('g1', 'Partie', 's1', 'r1', language: $language);
    }

    public function testTheIdentifiersOfASession(): void
    {
        foreach ([['', 'r1', null, 'slot'], ['s1', '', null, 'room'], ['s1', 'r1', '', 'calendar event']] as [$slot, $room, $event, $what]) {
            try {
                new Session('g1', 'Partie', $slot, $room, calendarEvent: $event);
                self::fail('An empty identifier was taken.');
            } catch (InvalidProgramme $invalid) {
                self::assertStringContainsString($what, $invalid->getMessage());
            }
        }

        $this->expectExceptionMessageIsOrContains('The title of a session is 1 to 200 characters long.');

        new Session('g1', ' ', 's1', 'r1');
    }

    public function testASignUp(): void
    {
        $at = new DateTimeImmutable('2027-04-01 12:00');
        $signUp = new SignUp('u1', 'g1', 'member:42', Role::Player, null, 2, $at);

        self::assertSame('u1', $signUp->id);
        self::assertSame('g1', $signUp->session);
        self::assertSame('member:42', $signUp->person);
        self::assertSame(Role::Player, $signUp->role);
        self::assertNull($signUp->table);
        self::assertSame(2, $signUp->asked);
        self::assertSame($at, $signUp->signedAt);
        self::assertFalse($signUp->isSeated());

        $seated = $signUp->seatAt(2);

        self::assertTrue($seated->isSeated());
        self::assertSame(2, $seated->table);
        self::assertEquals(new SignUp('u1', 'g1', 'member:42', Role::Player, 2, 2, $at), $seated);
    }

    public function testAPersonIsAReference(): void
    {
        $at = new DateTimeImmutable();

        self::assertSame(190, \strlen(new SignUp('u1', 'g1', str_repeat('a', 190), Role::Player, 1, null, $at)->person));

        foreach (['', str_repeat('a', 191)] as $person) {
            try {
                new SignUp('u1', 'g1', $person, Role::Player, 1, null, $at);
                self::fail('A bad reference was taken.');
            } catch (InvalidProgramme $invalid) {
                self::assertSame('The reference of a person is 1 to 190 bytes long.', $invalid->getMessage());
            }
        }
    }

    #[TestWith([0, null])]
    #[TestWith([null, 0])]
    #[TestWith([-1, null])]
    public function testTablesAreNumberedFromOne(?int $table, ?int $asked): void
    {
        $this->expectException(InvalidProgramme::class);
        $this->expectExceptionMessageIsOrContains('Tables are numbered from 1.');

        new SignUp('u1', 'g1', 'p', Role::Player, $table, $asked, new DateTimeImmutable());
    }

    public function testAGameMasterIsSeated(): void
    {
        self::assertSame(1, new SignUp('u1', 'g1', 'p', Role::GameMaster, 1, 1, new DateTimeImmutable())->table);

        $this->expectException(InvalidProgramme::class);
        $this->expectExceptionMessageIsOrContains('A game master runs a table: none waits.');

        new SignUp('u1', 'g1', 'p', Role::GameMaster, null, null, new DateTimeImmutable());
    }

    public function testTheSignUpChecksItsIdentifiers(): void
    {
        $this->expectExceptionMessageIsOrContains('The identifier of a session is 1 to 36 bytes long.');

        new SignUp('u1', '', 'p', Role::Player, 1, null, new DateTimeImmutable());
    }

    public function testTheExceptions(): void
    {
        $unknown = UnknownItem::of('room', 'A'.str_repeat('é', 79));

        self::assertInstanceOf(ConventionException::class, $unknown);
        self::assertSame(\sprintf('The programme has no room "A%s".', str_repeat('é', 63)), $unknown->getMessage());
        self::assertInstanceOf(ConventionException::class, InvalidProgramme::because('x'));

        $full = ProgrammeConflict::roomFull('B'.str_repeat('è', 79), 2, ['g1', 'g2']);
        self::assertInstanceOf(ConventionException::class, $full);
        self::assertSame(ConflictReason::RoomFull, $full->reason);
        self::assertSame(['g1', 'g2'], $full->sessions);
        self::assertSame(\sprintf('The room "B%s" has 2 table(s) free in that slot.', str_repeat('è', 63)), $full->getMessage());

        $busy = ProgrammeConflict::personBusy(['g3']);
        self::assertSame(ConflictReason::PersonBusy, $busy->reason);
        self::assertSame(['g3'], $busy->sessions);
        self::assertSame('The person already has a seat at a table at that time.', $busy->getMessage());

        $already = ProgrammeConflict::alreadySignedUp('g4');
        self::assertSame(ConflictReason::AlreadySignedUp, $already->reason);
        self::assertSame(['g4'], $already->sessions);
        self::assertSame('The person has already signed up for that session.', $already->getMessage());

        $master = ProgrammeConflict::noGameMasterSeat('g5');
        self::assertSame(ConflictReason::NoGameMasterSeat, $master->reason);
        self::assertSame(['g5'], $master->sessions);
        self::assertSame('Every table of the session already has its game master.', $master->getMessage());
    }
}
