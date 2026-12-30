<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use Phil\ConventionBundle\Domain\Contract\ProgrammeStore;
use Phil\ConventionBundle\Domain\Role;
use Phil\ConventionBundle\Domain\ValueObject\Fee;
use Phil\ConventionBundle\Domain\ValueObject\Room;
use Phil\ConventionBundle\Domain\ValueObject\Session;
use Phil\ConventionBundle\Domain\ValueObject\SignUp;
use Phil\ConventionBundle\Domain\ValueObject\Slot;
use Phil\Reservation\Interval;
use PHPUnit\Framework\TestCase;

/**
 * What every store of the programme does, run against each one.
 */
abstract class ProgrammeStoreContract extends TestCase
{
    abstract protected function store(): ProgrammeStore;

    public function testRooms(): void
    {
        $store = $this->store();
        $store->saveRoom(new Room('r2', 'Salle B', 3));
        $store->saveRoom(new Room('r1', 'Salle B', 2, 'venue'));
        $store->saveRoom(new Room('r3', 'Hall', 9));

        self::assertEquals(new Room('r1', 'Salle B', 2, 'venue'), $store->room('r1'));
        self::assertNull($store->room('r4'));
        self::assertSame(['r3', 'r1', 'r2'], array_map(static fn (Room $room): string => $room->id, $store->rooms()));

        $store->saveRoom(new Room('r1', 'Salle A', 4));

        self::assertEquals(new Room('r1', 'Salle A', 4), $store->room('r1'));
        self::assertCount(3, $store->rooms());

        $store->removeRoom('r1');

        self::assertNull($store->room('r1'));
        self::assertSame(['r3', 'r2'], array_map(static fn (Room $room): string => $room->id, $store->rooms()));
    }

    public function testSlots(): void
    {
        $store = $this->store();
        $store->saveSlot($this->slot('s2', 'Midi', '12:00', '14:00'));
        $store->saveSlot($this->slot('s3', 'Matin', '09:00', '13:00'));
        $store->saveSlot($this->slot('s1', 'Matin', '09:00', '12:00'));

        $slot = $store->slot('s2');

        self::assertNotNull($slot);
        self::assertSame('Midi', $slot->name);
        self::assertSame('America/Toronto', $slot->interval->start->getTimezone()->getName());
        self::assertEquals(new DateTimeImmutable('2027-05-01 12:00', new DateTimeZone('America/Toronto')), $slot->interval->start);
        self::assertEquals(new DateTimeImmutable('2027-05-01 14:00', new DateTimeZone('America/Toronto')), $slot->interval->end);
        self::assertNull($store->slot('s4'));
        self::assertSame(['s1', 's3', 's2'], array_map(static fn (Slot $slot): string => $slot->id, $store->slots()));

        $store->saveSlot($this->slot('s2', 'Soir', '19:00', '23:00'));

        self::assertSame('Soir', $store->slot('s2')?->name);
        self::assertSame(['s1', 's3', 's2'], array_map(static fn (Slot $slot): string => $slot->id, $store->slots()));

        $store->removeSlot('s1');

        self::assertSame(['s3', 's2'], array_map(static fn (Slot $slot): string => $slot->id, $store->slots()));
    }

    public function testSessions(): void
    {
        $store = $this->store();
        $store->saveSession(new Session('g2', 'Partie', 's1', 'r1', 2, 3, 5, 'fr-CA'));
        $store->saveSession(new Session('g1', 'Partie', 's2', 'r1'));
        $store->saveSession(new Session('g3', 'Autre', 's1', 'r2', calendarEvent: 'e1'));

        self::assertEquals(new Session('g2', 'Partie', 's1', 'r1', 2, 3, 5, 'fr-CA'), $store->session('g2'));
        self::assertEquals(new Session('g3', 'Autre', 's1', 'r2', calendarEvent: 'e1'), $store->session('g3'));
        self::assertNull($store->session('g4'));
        self::assertSame(['g3', 'g1', 'g2'], $this->ids($store->sessions()));
        self::assertSame(['g1', 'g2'], $this->ids($store->sessionsWhere(room: 'r1')));
        self::assertSame(['g3', 'g2'], $this->ids($store->sessionsWhere(slot: 's1')));
        self::assertSame(['g2'], $this->ids($store->sessionsWhere(room: 'r1', slot: 's1')));
        self::assertSame([], $store->sessionsWhere(room: 'r3'));

        $store->saveSession(new Session('g2', 'Partie', 's1', 'r1', 2, 3, 5, 'fr-CA', 'e2'));

        self::assertSame('e2', $store->session('g2')?->calendarEvent);
        self::assertCount(3, $store->sessions());
    }

    public function testSignUps(): void
    {
        $store = $this->store();
        $at = new DateTimeImmutable('2027-04-01 12:00:00.250000', new DateTimeZone('UTC'));
        $store->saveSignUp($b = new SignUp('u2', 'g1', 'ana', Role::Player, 1, null, $at));
        $store->saveSignUp($a = new SignUp('u1', 'g1', 'ben', Role::GameMaster, 2, 2, $at));
        $store->saveSignUp($c = new SignUp('u3', 'g1', 'cy', Role::Player, null, 2, $at->modify('-1 microsecond')));
        $store->saveSignUp($d = new SignUp('u4', 'g2', 'ana', Role::Player, null, null, $at->modify('+1 second')));

        self::assertEquals($b, $store->signUp('u2'));
        self::assertEquals($c, $store->signUp('u3'));
        self::assertSame('2027-04-01 12:00:00.249999', $store->signUp('u3')?->signedAt->format('Y-m-d H:i:s.u'));
        self::assertNull($store->signUp('u5'));
        self::assertEquals([$c, $a, $b], $store->signUpsOf('g1'));
        self::assertEquals([$b, $d], $store->signUpsOfPerson('ana'));
        self::assertSame([], $store->signUpsOfPerson('Ana'));

        $store->saveSignUp($c->seatAt(2));

        self::assertSame(2, $store->signUp('u3')?->table);

        $store->removeSignUp('u2');

        self::assertEquals([$d], $store->signUpsOfPerson('ana'));
    }

    public function testAFeeAndASourceAreKept(): void
    {
        $store = $this->store();
        $paid = new Session('g1', 'Partie', 's1', 'r1', fee: new Fee(1500, 'CAD'), source: 'tabletop.events:A1');
        $store->saveSession($paid);
        $store->saveSession(new Session('g2', 'Partie', 's1', 'r1', source: 'tabletop.events:a1'));
        $store->saveSession(new Session('g3', 'Partie', 's1', 'r1'));

        self::assertEquals($paid, $store->session('g1'));
        self::assertSame('g1', $store->sessionFromSource('tabletop.events:A1')?->id);
        self::assertSame('g2', $store->sessionFromSource('tabletop.events:a1')?->id);
        self::assertNull($store->sessionFromSource('tabletop.events:B1'));
        self::assertNull($store->session('g3')?->fee);
        self::assertNull($store->session('g3')?->source);
    }

    public function testTheSignUpsOfAnOrder(): void
    {
        $store = $this->store();
        $at = new DateTimeImmutable('2027-04-01 12:00:00', new DateTimeZone('UTC'));
        $store->saveSignUp($b = new SignUp('u2', 'g1', 'ana', Role::Player, 1, null, $at, 'NO-1'));
        $store->saveSignUp($a = new SignUp('u1', 'g2', 'ana', Role::Player, null, null, $at->modify('-1 second'), 'NO-1'));
        $store->saveSignUp(new SignUp('u3', 'g1', 'ben', Role::Player, 1, null, $at, 'no-1'));
        $store->saveSignUp(new SignUp('u4', 'g1', 'cy', Role::Player, 1, null, $at));

        self::assertEquals([$a, $b], $store->signUpsOfOrder('NO-1'));
        self::assertSame('no-1', $store->signUpsOfOrder('no-1')[0]->order ?? null);
        self::assertSame([], $store->signUpsOfOrder('NO-2'));
        self::assertNull($store->signUp('u4')?->order);
    }

    public function testRemovingASessionRemovesItsSignUps(): void
    {
        $store = $this->store();
        $store->saveSession(new Session('g1', 'Partie', 's1', 'r1'));
        $store->saveSession(new Session('g2', 'Partie', 's1', 'r1'));
        $store->saveSignUp(new SignUp('u1', 'g1', 'ana', Role::Player, 1, null, new DateTimeImmutable()));
        $store->saveSignUp(new SignUp('u2', 'g2', 'ana', Role::Player, 1, null, new DateTimeImmutable()));
        $store->removeSession('g1');

        self::assertNull($store->session('g1'));
        self::assertNotNull($store->session('g2'));
        self::assertSame([], $store->signUpsOf('g1'));
        self::assertCount(1, $store->signUpsOf('g2'));
    }

    public function testATransactionKeepsWhatItSavedOnlyIfItReturns(): void
    {
        $store = $this->store();

        self::assertSame('done', $store->transactional(static function () use ($store): string {
            $store->saveRoom(new Room('r1', 'Hall', 1));

            return 'done';
        }));

        try {
            $store->transactional(static function () use ($store): never {
                $store->saveRoom(new Room('r2', 'Bar', 1));
                $store->removeRoom('r1');

                throw new LogicException('stop');
            });
        } catch (LogicException $logicException) {
            self::assertSame('stop', $logicException->getMessage());
        }

        self::assertNotNull($store->room('r1'));
        self::assertNull($store->room('r2'));
    }

    public function testARefundIsRecordedOnce(): void
    {
        $store = $this->store();

        self::assertTrue($store->recordRefund('f1', 'A-1'));
        self::assertFalse($store->recordRefund('f1', 'A-1'));
        self::assertTrue($store->recordRefund('f2', 'A-1'));
    }

    public function testARefundOfATransactionThatFailedIsNotRecorded(): void
    {
        $store = $this->store();

        try {
            $store->transactional(static function () use ($store): never {
                $store->recordRefund('f1', 'A-1');

                throw new LogicException('stop');
            });
        } catch (LogicException) {
        }

        self::assertTrue($store->recordRefund('f1', 'A-1'));
    }

    /**
     * @param list<Session> $sessions
     *
     * @return list<string>
     */
    private function ids(array $sessions): array
    {
        return array_map(static fn (Session $session): string => $session->id, $sessions);
    }

    private function slot(string $id, string $name, string $start, string $end): Slot
    {
        $zone = new DateTimeZone('America/Toronto');

        return new Slot($id, $name, new Interval(new DateTimeImmutable('2027-05-01 '.$start, $zone), new DateTimeImmutable('2027-05-01 '.$end, $zone)));
    }
}
