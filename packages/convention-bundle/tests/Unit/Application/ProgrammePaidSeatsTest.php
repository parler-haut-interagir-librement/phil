<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Tests\Unit\Application;

use DateTimeImmutable;
use LogicException;
use Override;
use Phil\ConventionBundle\Application\Programme;
use Phil\ConventionBundle\Domain\Event\GameMasterWithdrew;
use Phil\ConventionBundle\Domain\Event\PaidSeatReleased;
use Phil\ConventionBundle\Domain\Event\ReleaseReason;
use Phil\ConventionBundle\Domain\Exception\InvalidProgramme;
use Phil\ConventionBundle\Domain\Role;
use Phil\ConventionBundle\Domain\ValueObject\Fee;
use Phil\ConventionBundle\Domain\ValueObject\Session;
use Phil\ConventionBundle\Infrastructure\Memory\InMemoryProgrammeStore;
use Phil\ConventionBundle\Tests\Unit\Fixture\RecordingDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Programme::class)]
final class ProgrammePaidSeatsTest extends TestCase
{
    private InMemoryProgrammeStore $store;

    private RecordingDispatcher $events;

    private Programme $programme;

    private Session $paid;

    private Session $free;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryProgrammeStore();
        $this->events = new RecordingDispatcher();
        $this->programme = new Programme($this->store, new MockClock('2027-04-01 12:00:00', 'UTC'), events: $this->events);
        $room = $this->programme->addRoom('Hall', 4);
        $slot = $this->programme->addSlot('Matin', new DateTimeImmutable('2027-05-01 09:00 UTC'), new DateTimeImmutable('2027-05-01 13:00 UTC'));
        $this->paid = $this->programme->schedule('Partie payante', $slot->id, $room->id, 2, 1, 1, fee: new Fee(1500, 'CAD'), source: 'tabletop.events:1');
        $this->free = $this->programme->schedule('Partie libre', $this->programme->addSlot('Soir', new DateTimeImmutable('2027-05-01 19:00 UTC'), new DateTimeImmutable('2027-05-01 23:00 UTC'))->id, $room->id);
    }

    public function testASessionIsScheduledWithItsFeeAndSource(): void
    {
        self::assertEquals(new Fee(1500, 'CAD'), $this->paid->fee);
        self::assertSame('tabletop.events:1', $this->paid->source);
        self::assertEquals($this->paid, $this->store->sessionFromSource('tabletop.events:1'));
        self::assertNull($this->free->fee);
        self::assertNull($this->free->source);
    }

    public function testAPaidSeatIsTakenThroughItsOrder(): void
    {
        $signUp = $this->programme->signUp($this->paid->id, 'ana', order: 'NO-1');
        $master = $this->programme->signUp($this->paid->id, 'ben', Role::GameMaster);

        self::assertSame('NO-1', $signUp->order);
        self::assertSame(1, $signUp->table);
        self::assertNull($master->order);
        self::assertEquals([$signUp], $this->programme->paidBy('NO-1'));
        self::assertSame([], $this->programme->paidBy('NO-2'));
    }

    public function testAPlayerOfAPaidSessionSignsUpThroughAnOrder(): void
    {
        $this->expectException(InvalidProgramme::class);
        $this->expectExceptionMessageIsOrContains('A player of a paid session signs up through the order that paid the seat; a game master pays nothing.');

        $this->programme->signUp($this->paid->id, 'ana');
    }

    public function testAGameMasterPaysNothing(): void
    {
        $this->expectException(InvalidProgramme::class);
        $this->expectExceptionMessageIsOrContains('A player of a paid session signs up through the order that paid the seat; a game master pays nothing.');

        $this->programme->signUp($this->paid->id, 'ben', Role::GameMaster, order: 'NO-1');
    }

    public function testAFreeSessionTakesNoOrder(): void
    {
        $this->expectException(InvalidProgramme::class);
        $this->expectExceptionMessageIsOrContains('A free session takes no order.');

        $this->programme->signUp($this->free->id, 'ana', order: 'NO-1');
    }

    public function testAPaidSeatWithdrawnIsToldOnceCommitted(): void
    {
        $seated = $this->programme->signUp($this->paid->id, 'ana', order: 'NO-1');
        $waiting = $this->programme->signUp($this->paid->id, 'ben', table: 1, order: 'NO-2');
        $this->programme->signUp($this->free->id, 'cy');

        $moved = $this->programme->withdraw($seated->id);

        self::assertSame($waiting->id, $moved?->id);
        self::assertEquals([new PaidSeatReleased($seated, 'NO-1', new Fee(1500, 'CAD'), ReleaseReason::Withdrawn)], $this->events->events);

        $this->programme->withdraw($this->programme->paidBy('NO-2')[0]->id, ReleaseReason::Refunded);
        $this->programme->withdraw($this->store->signUpsOfPerson('cy')[0]->id);

        self::assertCount(1, $this->events->events);
        self::assertSame([], $this->programme->paidBy('NO-2'));
    }

    public function testAPaidSeatOnTheWaitingListIsToldToo(): void
    {
        $this->programme->signUp($this->paid->id, 'ana', table: 1, order: 'NO-1');
        $waiting = $this->programme->signUp($this->paid->id, 'ben', table: 1, order: 'NO-2');

        self::assertNull($this->programme->withdraw($waiting->id, ReleaseReason::Withdrawn));
        self::assertEquals([new PaidSeatReleased($waiting, 'NO-2', new Fee(1500, 'CAD'), ReleaseReason::Withdrawn)], $this->events->events);
    }

    public function testOneWaitingWhoWithdrawsSeatsNobody(): void
    {
        $this->programme->signUp($this->paid->id, 'ana', order: 'NO-1');
        $this->programme->signUp($this->paid->id, 'ben', order: 'NO-2');

        $first = $this->programme->signUp($this->paid->id, 'cy', order: 'NO-3');
        $second = $this->programme->signUp($this->paid->id, 'dee', order: 'NO-4');

        self::assertNull($first->table);
        self::assertNull($this->programme->withdraw($first->id));
        self::assertEquals([$second], $this->programme->seats($this->paid->id)->waiting);
    }

    public function testACancelledSessionTellsEachPaidSeat(): void
    {
        $ana = $this->programme->signUp($this->paid->id, 'ana', order: 'NO-1');
        $this->programme->signUp($this->paid->id, 'ben', Role::GameMaster);
        $cy = $this->programme->signUp($this->paid->id, 'cy', order: 'NO-2');
        $this->programme->signUp($this->free->id, 'ana');

        $this->programme->cancelSession($this->paid->id);
        $this->programme->cancelSession($this->free->id);

        self::assertEquals([
            new PaidSeatReleased($ana, 'NO-1', new Fee(1500, 'CAD'), ReleaseReason::SessionCancelled),
            new PaidSeatReleased($cy, 'NO-2', new Fee(1500, 'CAD'), ReleaseReason::SessionCancelled),
        ], $this->events->events);
        self::assertSame([], $this->programme->paidBy('NO-1'));
    }

    public function testAFailingListenerDoesNotKeepTheOtherPaidSeatsFromBeingTold(): void
    {
        foreach (['ana' => 'NO-1', 'ben' => 'NO-2', 'cy' => 'NO-3'] as $person => $order) {
            $this->programme->signUp($this->paid->id, $person, order: $order);
        }

        $first = new RuntimeException('The mail server is down.');
        $this->events->failures = [$first, new LogicException('Another failure.')];

        try {
            $this->programme->cancelSession($this->paid->id);
            self::fail('The failure of the listener was hidden.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame($first, $runtimeException);
        }

        self::assertSame(['NO-1', 'NO-2', 'NO-3'], array_map(static fn (object $event): ?string => $event instanceof PaidSeatReleased ? $event->order : null, $this->events->events));
        self::assertNull($this->store->session($this->paid->id));
    }

    public function testAGameMasterWhoLeavesTellsTheTablesPlayers(): void
    {
        $session = $this->programme->schedule('Partie à deux tables', $this->free->slot, $this->free->room, 2, 1, 3);
        $this->programme->signUp($session->id, 'gm1', Role::GameMaster);
        $master = $this->programme->signUp($session->id, 'gm2', Role::GameMaster);
        $this->programme->signUp($session->id, 'ana', table: 2);
        $this->programme->signUp($session->id, 'ben', table: 1);
        $this->programme->signUp($session->id, 'cy', table: 2);

        self::assertNull($this->programme->withdraw($master->id));
        self::assertEquals([new GameMasterWithdrew($session->id, 2, 'gm2', ['ana', 'cy'])], $this->events->events);

        $seats = $this->programme->seats($session->id);

        self::assertNull($seats->tables[1]->gameMaster);
        self::assertSame(['ana', 'cy'], $seats->tables[1]->players);
        self::assertSame(2, $this->programme->signUp($session->id, 'gm3', Role::GameMaster)->table);
    }

    public function testNothingIsToldWithoutADispatcher(): void
    {
        $programme = new Programme($this->store, new MockClock('2027-04-01 12:00:00', 'UTC'));
        $signUp = $programme->signUp($this->paid->id, 'ana', order: 'NO-1');
        $programme->withdraw($signUp->id);
        $programme->signUp($this->paid->id, 'ben', Role::GameMaster);
        $programme->withdraw($this->store->signUpsOfPerson('ben')[0]->id);
        $programme->cancelSession($this->paid->id);

        self::assertSame([], $this->events->events);
    }
}
