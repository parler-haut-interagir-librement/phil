<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Application;

use Override;
use Phil\CarpoolBundle\Application\Rides;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Enum\Refusal;
use Phil\CarpoolBundle\Domain\Event\RideCancelled;
use Phil\CarpoolBundle\Domain\Event\RideChanged;
use Phil\CarpoolBundle\Domain\Event\RideOffered;
use Phil\CarpoolBundle\Domain\Model\Ride;
use Phil\CarpoolBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\CarpoolBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\CarpoolBundle\Application')]
#[CoversNamespace('Phil\CarpoolBundle\Domain')]
#[CoversNamespace('Phil\CarpoolBundle\Infrastructure\Doctrine')]
final class RidesTest extends TestCase
{
    use AssertsRefusal;

    private World $world;

    #[Override]
    protected function setUp(): void
    {
        $this->world = new World();
        $this->world->event();
    }

    /**
     * Fills an event with rows as `offer()` would write them, without its thousand locks.
     */
    private function fill(int $count, string $event): void
    {
        $connection = $this->world->entityManager->getConnection();
        /** @var array<string, mixed> $row */
        $row = $connection->fetchAssociative('SELECT * FROM phil_carpool_ride LIMIT 1');

        for ($i = 0; $i < $count; ++$i) {
            $connection->insert('phil_carpool_ride', ['id' => \sprintf('00000000-0000-7000-8000-%012d', $i), 'event_id' => $event, 'driver' => 'other', 'driver_key' => 'other'] + $row);
        }
    }

    public function testARideIsOfferedAndTold(): void
    {
        $ride = $this->world->ride();

        self::assertSame([World::EVENT, 'driver', Direction::ToEvent, null], [$ride->event, $ride->driver, $ride->direction, $ride->other()]);
        self::assertSame('2027-03-20 12:00:00', $ride->offeredAt()->format('Y-m-d H:i:s'));
        self::assertEquals([new RideOffered(World::EVENT, $ride->id)], $this->world->dispatcher->events);
        self::assertSame([1, 1, 0, 0], $this->world->rows());
        self::assertNotFound('event', fn (): Ride => $this->world->ride(event: 'autumn'));
    }

    public function testBothWaysPointToEachOther(): void
    {
        [$there, $back] = $this->world->bothWays();
        $this->world->entityManager->clear();

        self::assertSame([Direction::ToEvent, Direction::FromEvent], [$there->direction, $back->direction]);
        self::assertSame([$back->id, $there->id], [$this->world->repository->ride($there->id)?->other(), $this->world->repository->ride($back->id)?->other()]);
        self::assertEquals([new RideOffered(World::EVENT, $there->id), new RideOffered(World::EVENT, $back->id)], $this->world->dispatcher->events);
    }

    public function testTheWayBackLeavesAfterTheWayThere(): void
    {
        foreach (['2027-04-10 10:00', '2027-04-10 09:59'] as $back) {
            self::assertRefused(Refusal::ReturnBeforeOutbound, fn (): array => $this->world->rides->offerBothWays(World::EVENT, 'driver', World::offer('2027-04-10 10:00'), World::offer($back)));
        }

        self::assertSame([1, 0, 0, 0], $this->world->rows());
    }

    public function testNeitherWayIsKeptWhenOneIsRefused(): void
    {
        self::assertRefused(Refusal::Departure, fn (): array => $this->world->rides->offerBothWays(World::EVENT, 'driver', World::offer(), World::offer('2027-04-18 18:00:01')));
        self::assertSame([1, 0, 0, 0], $this->world->rows());
        self::assertSame([], $this->world->dispatcher->events);
    }

    public function testTheDeparturesAcceptedIncludeTheirBounds(): void
    {
        foreach (['2027-04-03 09:00', '2027-04-11 18:00'] as $departure) {
            $this->world->ride(offer: World::offer($departure));
        }

        foreach (['2027-04-10 09:00', '2027-04-18 18:00'] as $departure) {
            $this->world->ride(offer: World::offer($departure), direction: Direction::FromEvent);
        }

        foreach ([[Direction::ToEvent, '2027-04-03 08:59:59'], [Direction::ToEvent, '2027-04-11 18:00:01'], [Direction::FromEvent, '2027-04-10 08:59:59'], [Direction::FromEvent, '2027-04-18 18:00:01']] as [$direction, $departure]) {
            self::assertRefused(Refusal::Departure, fn (): Ride => $this->world->ride(offer: World::offer($departure), direction: $direction));
        }
    }

    public function testARideLeavesInTheFuture(): void
    {
        $this->world->travel('2027-04-10 06:30');

        self::assertRefused(Refusal::Departure, fn (): Ride => $this->world->ride());
        self::assertSame(3, $this->world->ride(offer: World::offer('2027-04-10 06:30:01'))->seats());
    }

    public function testACarHasNoMoreSeatsThanConfigured(): void
    {
        self::assertSame(7, $this->world->ride(offer: World::offer(seats: 7, contribution: '1.00'))->seats());
        self::assertRefused(Refusal::Seats, fn (): Ride => $this->world->ride(offer: World::offer(seats: 8, contribution: '1.00')), ['%max%' => 7]);
        self::assertRefused(Refusal::TooMuch, fn (): Ride => $this->world->ride(offer: World::offer(contribution: '18.91')), ['%ceiling%' => '18.90', '%currency%' => 'CAD', '%kilometers%' => 140, '%seats%' => 3]);
    }

    public function testADriverOffersTenRidesAtMostAtAnEvent(): void
    {
        for ($i = 0; $i < 9; ++$i) {
            $this->world->ride();
        }

        self::assertRefused(Refusal::TooManyRides, fn (): array => $this->world->bothWays(), ['%max%' => 10]);
        $this->world->ride();
        self::assertRefused(Refusal::TooManyRides, fn (): Ride => $this->world->ride(), ['%max%' => 10]);

        $this->world->event('autumn');
        self::assertSame('autumn', $this->world->ride(event: 'autumn')->event);
        self::assertSame('other', $this->world->ride('other')->driver);
    }

    public function testAnEventHoldsAThousandRides(): void
    {
        $this->world->ride();
        $this->fill(997, World::EVENT);

        $this->world->bothWays('second');
        self::assertRefused(Refusal::EventFull, fn (): Ride => $this->world->ride('third'));
        self::assertSame(1000, $this->world->repository->countRides(World::EVENT));
    }

    public function testARideChangedTellsThePassengersAccepted(): void
    {
        $ride = $this->world->ride();
        $this->world->accepted($ride, 'ada', 2);
        $this->world->ask($ride, 'bob');
        $this->world->dispatcher->flush();

        $changed = $this->world->rides->change($ride->id, 'driver', World::offer('2027-04-10 07:00', seats: 2, contribution: '9.00'));

        self::assertSame([2, '9.00', '2027-04-10 07:00'], [$changed->seats(), $changed->contribution()->toDecimal(), $changed->departsAt(World::at('now')->getTimezone())->format('Y-m-d H:i')]);
        self::assertEquals([new RideChanged(World::EVENT, $ride->id, ['ada'])], $this->world->dispatcher->flush());

        self::assertRefused(Refusal::SeatsTaken, fn (): Ride => $this->world->rides->change($ride->id, 'driver', World::offer(seats: 1, contribution: '9.00')), ['%taken%' => 2]);
        self::assertRefused(Refusal::ContributionRaised, fn (): Ride => $this->world->rides->change($ride->id, 'driver', World::offer(contribution: '9.01')));
        self::assertRefused(Refusal::Departure, fn (): Ride => $this->world->rides->change($ride->id, 'driver', World::offer('2027-04-12 07:00', contribution: '9.00')));
        self::assertSame([], $this->world->dispatcher->events);
        self::assertSame(2, $this->world->repository->ride($ride->id)?->seats());
    }

    public function testARideWithoutAPassengerChangesFreely(): void
    {
        $ride = $this->world->ride();
        $this->world->ask($ride, 'ada', 3);
        $this->world->dispatcher->flush();

        self::assertSame('18.00', $this->world->rides->change($ride->id, 'driver', World::offer(contribution: '18.00'))->contribution()->toDecimal());
        self::assertSame(1, $this->world->rides->change($ride->id, 'driver', World::offer(seats: 1))->seats());
        self::assertEquals([new RideChanged(World::EVENT, $ride->id, []), new RideChanged(World::EVENT, $ride->id, [])], $this->world->dispatcher->flush());
    }

    public function testARideThatLeftChangesNoMore(): void
    {
        $ride = $this->world->ride();
        $this->world->travel('2027-04-10 06:30');

        self::assertRefused(Refusal::Departed, fn (): Ride => $this->world->rides->change($ride->id, 'driver', World::offer('2027-04-11 07:00')));
    }

    public function testOnlyTheDriverReachesTheirRide(): void
    {
        $ride = $this->world->ride();

        foreach (['other', 'Driver'] as $stranger) {
            self::assertNotFound('ride', fn (): Ride => $this->world->rides->change($ride->id, $stranger, World::offer()));
            self::assertNotFound('ride', fn () => $this->world->rides->cancel($ride->id, $stranger));
        }

        self::assertNotFound('ride', fn () => $this->world->rides->cancel('01963a1e-0000-7000-8000-000000000009', 'driver'));
        self::assertNotFound('ride', fn () => $this->world->rides->cancel("a\0", 'driver'));
        self::assertSame([1, 1, 0, 0], $this->world->rows());
    }

    public function testARideCancelledGoesWithItsRequestsAndLeavesTheOtherWay(): void
    {
        [$there, $back] = $this->world->bothWays();
        $this->world->accepted($there, 'ada');
        $this->world->seats->decline($this->world->ask($there, 'eve')->id, 'driver');
        $this->world->ask($there, 'bob');
        $this->world->ask($back, 'ada');
        $this->world->dispatcher->flush();

        $this->world->rides->cancel($there->id, 'driver');

        self::assertEquals([new RideCancelled(World::EVENT, $there->id, 'driver', ['ada', 'bob'])], $this->world->dispatcher->flush());
        self::assertSame([1, 1, 1, 0], $this->world->rows());
        $this->world->entityManager->clear();
        self::assertNull($this->world->repository->ride($back->id)?->other());

        $this->world->rides->cancel($back->id, 'driver');
        self::assertSame([1, 0, 0, 0], $this->world->rows());
    }

    public function testTheTeamRemovesARideOfItsEventOnly(): void
    {
        $ride = $this->world->ride();
        $this->world->event('autumn');
        $this->world->dispatcher->flush();

        self::assertNotFound('ride', fn () => $this->world->rides->removeFrom('autumn', $ride->id));
        self::assertNotFound('ride', fn () => $this->world->rides->removeFrom(World::EVENT, 'none'));
        self::assertSame([2, 1, 0, 0], $this->world->rows());

        $this->world->rides->removeFrom(World::EVENT, $ride->id);
        self::assertEquals([new RideCancelled(World::EVENT, $ride->id, 'driver', [])], $this->world->dispatcher->flush());
        self::assertSame([2, 0, 0, 0], $this->world->rows());
    }

    public function testNothingIsToldWithoutADispatcher(): void
    {
        $rides = new Rides($this->world->repository, $this->world->costs, $this->world->clock);
        $ride = $rides->offer(World::EVENT, 'driver', Direction::ToEvent, World::offer());
        $rides->change($ride->id, 'driver', World::offer());
        $rides->cancel($ride->id, 'driver');
        $rides->removeFrom(World::EVENT, $rides->offer(World::EVENT, 'driver', Direction::ToEvent, World::offer())->id);

        self::assertSame([7, [1, 0, 0, 0]], [$rides->maxSeats, $this->world->rows()]);
    }

    public function testThePassengersToldAreAListWhoeverAskedBefore(): void
    {
        $ride = $this->world->ride();
        $this->world->ask($ride, 'waiting');
        $this->world->clock->modify('+1 minute');
        $this->world->accepted($ride, 'ada');
        $this->world->dispatcher->flush();
        $this->world->rides->change($ride->id, 'driver', World::offer());

        self::assertEquals([new RideChanged(World::EVENT, $ride->id, ['ada'])], $this->world->dispatcher->flush());
    }
}
