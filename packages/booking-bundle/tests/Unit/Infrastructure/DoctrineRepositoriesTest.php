<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Infrastructure;

use Phil\BookingBundle\Domain\Model\BookingLink;
use Phil\BookingBundle\Domain\Model\GuestAppointment;
use Phil\BookingBundle\Domain\Model\TimeProposal;
use Phil\BookingBundle\Domain\ProposalStatus;
use Phil\BookingBundle\Infrastructure\Console\PurgeCommand;
use Phil\BookingBundle\Infrastructure\Doctrine\DoctrineBookingLinkRepository;
use Phil\BookingBundle\Infrastructure\Doctrine\DoctrineGuestAppointmentRepository;
use Phil\BookingBundle\Infrastructure\Doctrine\DoctrineTimeProposalRepository;
use Phil\BookingBundle\Tests\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(DoctrineGuestAppointmentRepository::class)]
#[CoversClass(DoctrineBookingLinkRepository::class)]
#[CoversClass(DoctrineTimeProposalRepository::class)]
#[CoversClass(PurgeCommand::class)]
#[CoversClass(BookingLink::class)]
#[CoversClass(GuestAppointment::class)]
#[CoversClass(TimeProposal::class)]
final class DoctrineRepositoriesTest extends TestCase
{
    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testTheAppointmentsOfAPerson(): void
    {
        $signedIn = $this->world->bookings->book('consultation', World::at('2027-03-03 11:00'), World::guest('Ada', 'ada@example.org'), holder: 'user-1');
        $this->world->clock->modify('+1 minute');
        $later = $this->world->bookings->book('consultation', World::at('2027-03-03 10:00'), World::guest('Ada', 'Ada@Example.org'));
        $this->world->clock->modify('+1 minute');
        $last = $this->world->bookings->book('consultation', World::at('2027-03-03 09:00'), World::guest('Ada', 'ada@example.org'));
        $this->world->bookings->book('consultation', World::at('2027-03-03 13:00'), World::guest('Bob', 'bob@example.org'));

        self::assertSame([$signedIn], $this->world->guests->about('user-1'));
        // The account holds the first one: another person may have booked under this address.
        self::assertSame([$later, $last], $this->world->guests->about(' ADA@example.org '));
        self::assertSame([], $this->world->guests->about('nobody'));

        $this->world->guests->remove();
        $this->world->guests->remove($later, $last);
        self::assertSame([], $this->world->guests->about('ada@example.org'));
        self::assertNull($this->world->guests->get($later->reservation));
        self::assertSame(2, $this->world->count(GuestAppointment::TABLE));
        self::assertNotNull($this->world->reservationRows->get($later->reservation));
    }

    public function testAnAppointmentWhoseReservationIsGoneIsStillFoundByItsAddress(): void
    {
        $booked = $this->world->bookings->book('consultation', World::at('2027-03-03 11:00'), World::guest(), holder: 'user-1');
        $this->world->entityManager->getConnection()->executeStatement('DELETE FROM phil_reservation');

        self::assertSame([$booked], $this->world->guests->about('ada@example.org'));
    }

    public function testAHolderColumnThatFoldsCaseGivesNoAppointmentOfAnother(): void
    {
        $connection = $this->world->entityManager->getConnection();
        $table = $connection->fetchOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'phil_reservation'");
        self::assertIsString($table);
        $folding = preg_replace('/\bholder VARCHAR\(\d+\)/', '$0 COLLATE NOCASE', $table, -1, $changed);
        self::assertSame(1, $changed);
        $connection->executeStatement('DROP TABLE phil_reservation');
        $connection->executeStatement((string) $folding);

        $booked = $this->world->bookings->book('consultation', World::at('2027-03-03 11:00'), World::guest(), holder: 'Ann');

        self::assertNotFalse($connection->fetchOne("SELECT id FROM phil_reservation WHERE holder = 'ann'"));
        self::assertSame([], $this->world->guests->about('ann'));
        self::assertSame([$booked], $this->world->guests->about('Ann'));
    }

    public function testTheLinksOfAType(): void
    {
        $now = $this->world->clock->now();
        $links = [];

        foreach (['private', 'private', 'intake', 'private'] as $type) {
            $links[] = $link = BookingLink::create($type, 1, $now->modify('+1 day'), $now);
            $this->world->links->save($link);
            usleep(2_000);
        }

        self::assertSame([$links[3], $links[1], $links[0]], $this->world->links->ofType('private'));
        self::assertSame([$links[3], $links[1]], $this->world->links->ofType('private', 2));
    }

    public function testAUseIsTakenAndGivenBack(): void
    {
        $now = $this->world->clock->now();
        $link = BookingLink::create('private', 1, $now->modify('+1 day'), $now);
        $this->world->links->save($link);
        $this->world->links->giveBack($link->id);
        self::assertSame(0, $link->uses());

        self::assertFalse($this->world->links->take($link->id, $now->modify('+1 day')));
        self::assertTrue($this->world->links->take($link->id, $now->modify('+1 day -1 second')));
        self::assertSame(1, $link->uses());
        self::assertFalse($this->world->links->take($link->id, $now));

        $this->world->links->giveBack($link->id);
        self::assertSame(0, $link->uses());

        $link->revoke();
        $this->world->links->save($link);
        self::assertFalse($this->world->links->take($link->id, $now));
        self::assertFalse($this->world->links->take('unknown', $now));

        // A link let go is read again with its uses; a closed entity manager reads nothing.
        $this->world->entityManager->close();
        $this->world->links->giveBack($link->id);
        self::assertSame(0, $link->uses());
    }

    public function testAProposalIsClaimedOnce(): void
    {
        $now = $this->world->clock->now();
        $proposal = TimeProposal::create('consultation', 30, [World::at('2027-03-03 10:00')], $now->modify('+1 day'), $now);
        $this->world->proposals->save($proposal);
        $this->world->proposals->reopen($proposal->id);

        self::assertFalse($this->world->proposals->claim($proposal->id, $now->modify('+1 day')));
        self::assertTrue($this->world->proposals->claim($proposal->id, $now->modify('+1 day -1 second')));
        self::assertSame(ProposalStatus::Accepted, $proposal->status());
        self::assertFalse($this->world->proposals->claim($proposal->id, $now));

        $this->world->proposals->reopen($proposal->id);
        self::assertSame(ProposalStatus::Open, $proposal->status());

        self::assertTrue($this->world->proposals->claim($proposal->id, $now));
        $proposal->acceptedBy('0193a0c4-7f1e-7b55-9a8e-3c1d2e4f5a6b');
        $this->world->proposals->save($proposal);
        $this->world->proposals->reopen($proposal->id);
        self::assertSame(ProposalStatus::Accepted, $proposal->status());

        $this->world->entityManager->close();
        $this->world->proposals->reopen($proposal->id);
        self::assertSame(ProposalStatus::Accepted, $proposal->status());
    }

    public function testThePurgeKeepsWhatEndedAtTheLimit(): void
    {
        $now = $this->world->clock->now();
        $old = $now->modify('-100 days');

        foreach (['-90 days', '-90 days -1 second'] as $ended) {
            $moment = $now->modify($ended);
            $this->world->guests->save(GuestAppointment::of('r'.$ended, 'consultation', World::guest(), $moment, $old));
            $this->world->links->save(BookingLink::create('private', 1, $moment, $old));
            $this->world->proposals->save(TimeProposal::create('consultation', 30, [$now], $moment, $old));
            $this->world->proposals->save(TimeProposal::create('consultation', 30, [$now], $moment, $old));
        }

        $this->world->proposals->save(TimeProposal::create('consultation', 30, [$now], $now->modify('-91 days'), $old));
        $tester = new CommandTester(new Command('phil:booking:purge', new PurgeCommand($this->world->guests, $this->world->links, $this->world->proposals, $this->world->clock, 90)));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('1 appointments, 1 links and 3 proposals deleted.', $tester->getDisplay());
        self::assertSame([1, 1, 2], [$this->world->count(GuestAppointment::TABLE), $this->world->count(BookingLink::TABLE), $this->world->count(TimeProposal::TABLE)]);

        $tester->execute([]);
        self::assertStringContainsString('0 appointments, 0 links and 0 proposals deleted.', $tester->getDisplay());
    }

    public function testARowIsWrittenAtOnce(): void
    {
        $appointment = GuestAppointment::of('r-1', 'consultation', World::guest('Élodie', 'élodie@example.org'), World::at('2027-03-03 11:00'), $this->world->clock->now());
        $this->world->guests->save($appointment);
        $this->world->entityManager->clear();

        self::assertSame('Élodie', $this->world->guests->get('r-1')?->name);
        self::assertCount(1, $this->world->guests->about('ÉLODIE@example.org'));
    }

    public function testAHundredLinksAreListedByDefault(): void
    {
        $now = $this->world->clock->now();

        for ($i = 0; $i < 102; ++$i) {
            $this->world->entityManager->persist(BookingLink::create('private', 1, $now->modify('+1 day'), $now));
        }

        $this->world->entityManager->flush();
        self::assertCount(100, $this->world->links->ofType('private'));
    }

    public function testAnUnknownProposalIsNotClaimed(): void
    {
        self::assertFalse($this->world->proposals->claim('unknown', $this->world->clock->now()));
    }

    /**
     * @return iterable<string, array{class-string, string, int, bool}>
     */
    public static function columns(): iterable
    {
        yield 'the link' => [BookingLink::class, 'id', 36, true];
        yield 'the type of a link' => [BookingLink::class, 'type', 64, false];
        yield 'the appointment' => [GuestAppointment::class, 'reservation', 36, true];
        yield 'the type of an appointment' => [GuestAppointment::class, 'type', 64, false];
        yield 'the language of a visitor' => [GuestAppointment::class, 'locale', 32, false];
        yield 'the proposal' => [TimeProposal::class, 'id', 36, true];
        yield 'the type of a proposal' => [TimeProposal::class, 'type', 64, false];
    }

    /**
     * SQLite keeps any length: what MySQL and PostgreSQL hold is read in the mapping.
     *
     * @param class-string $entity
     */
    #[DataProvider('columns')]
    public function testTheLengthOfAColumn(string $entity, string $field, int $length, bool $fixed): void
    {
        $mapping = $this->world->entityManager->getClassMetadata($entity)->getFieldMapping($field);

        self::assertSame([$length, $fixed], [$mapping->length, $mapping->options['fixed'] ?? false]);
    }
}
