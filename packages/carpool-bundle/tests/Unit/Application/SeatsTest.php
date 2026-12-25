<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Application;

use Closure;
use Override;
use Phil\CarpoolBundle\Application\Seats;
use Phil\CarpoolBundle\Domain\Contract\CarpoolRepository;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Enum\Refusal;
use Phil\CarpoolBundle\Domain\Enum\RequestStatus;
use Phil\CarpoolBundle\Domain\Event\SeatAccepted;
use Phil\CarpoolBundle\Domain\Event\SeatDeclined;
use Phil\CarpoolBundle\Domain\Event\SeatRequested;
use Phil\CarpoolBundle\Domain\Event\SeatWithdrawn;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Domain\Model\Ride;
use Phil\CarpoolBundle\Domain\Model\SeatRequest;
use Phil\CarpoolBundle\Domain\Model\WaitingPassenger;
use Phil\CarpoolBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\CarpoolBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\CarpoolBundle\Application')]
#[CoversNamespace('Phil\CarpoolBundle\Domain')]
#[CoversNamespace('Phil\CarpoolBundle\Infrastructure\Doctrine')]
final class SeatsTest extends TestCase
{
    use AssertsRefusal;

    private World $world;

    #[Override]
    protected function setUp(): void
    {
        $this->world = new World();
        $this->world->event();
    }

    private function propose(Ride $ride, string $member, int $seats = 1): SeatRequest
    {
        $waiting = $this->world->waiting->join(World::EVENT, $ride->direction, $member, new Area('Verdun'), $seats);

        return $this->world->waiting->propose(World::EVENT, $waiting->id, $ride->id);
    }

    public function testARequestIsAskedAndTold(): void
    {
        $ride = $this->world->ride();
        $this->world->dispatcher->flush();
        $this->world->clock->sleep(60);

        $request = $this->world->ask($ride, 'ada', 3);

        self::assertSame([$ride->id, 'ada', 3, RequestStatus::Pending], [$request->ride, $request->passenger, $request->seats(), $this->world->stored($request)->status()]);
        self::assertSame('12:01', $request->askedAt()->format('H:i'));
        self::assertEquals([new SeatRequested(World::EVENT, $ride->id, $request->id, 'driver')], $this->world->dispatcher->flush());
    }

    public function testARequestIsRefused(): void
    {
        $ride = $this->world->ride();

        self::assertRefused(Refusal::OwnRide, fn (): SeatRequest => $this->world->ask($ride, 'driver'));
        self::assertRefused(Refusal::NotEnoughSeats, fn (): SeatRequest => $this->world->ask($ride, 'ada', 4));
        self::assertRefused(Refusal::Seats, fn (): SeatRequest => $this->world->ask($ride, 'ada', 0), ['%max%' => 50]);
        self::assertRefused(Refusal::Identifier, fn (): SeatRequest => $this->world->ask($ride, "ada\n"));
        self::assertNotFound('ride', fn (): array => $this->world->seats->ask('none', 'ada'));

        $this->world->ask($ride, 'ada');
        self::assertRefused(Refusal::AlreadyAsked, fn (): SeatRequest => $this->world->ask($ride, 'ada'));

        $this->world->travel('2027-04-10 06:30');
        self::assertRefused(Refusal::Departed, fn (): SeatRequest => $this->world->ask($ride, 'bob'));
        self::assertSame([1, 1, 1, 0], $this->world->rows());
    }

    public function testBothWaysAreAskedForOrNeither(): void
    {
        [$there, $back] = $this->world->bothWays();
        $this->world->dispatcher->flush();

        [$first, $second] = $this->world->seats->ask($there->id, 'ada', 2, bothWays: true);
        self::assertSame([$there->id, $back->id, 2, 2], [$first->ride, $second->ride, $first->seats(), $second->seats()]);
        self::assertEquals([new SeatRequested(World::EVENT, $there->id, $first->id, 'driver'), new SeatRequested(World::EVENT, $back->id, $second->id, 'driver')], $this->world->dispatcher->flush());

        $this->world->accepted($back, 'bob', 2);
        $this->world->dispatcher->flush();
        self::assertRefused(Refusal::NotEnoughSeats, fn (): array => $this->world->seats->ask($there->id, 'eve', 2, bothWays: true));
        self::assertSame([], $this->world->dispatcher->flush());
        self::assertSame([1, 2, 3, 0], $this->world->rows());

        $single = $this->world->ride('single');
        self::assertNotFound('ride', fn (): array => $this->world->seats->ask($single->id, 'eve', 1, bothWays: true));
    }

    public function testAPassengerHasTenRequestsAtMostWithoutAnAnswer(): void
    {
        $rides = [];

        for ($i = 0; $i < 5; ++$i) {
            array_push($rides, ...$this->world->bothWays('driver-'.$i));
        }

        $extra = $this->world->bothWays('driver-5');

        $request = $this->world->ask($rides[0], 'ada');

        foreach (\array_slice($rides, 1, 8) as $ride) {
            $this->world->ask($ride, 'ada');
        }

        self::assertRefused(Refusal::TooManyRequests, fn (): array => $this->world->seats->ask($extra[0]->id, 'ada', 1, bothWays: true), ['%max%' => 10]);
        $this->world->ask($rides[9], 'ada');
        self::assertRefused(Refusal::TooManyRequests, fn (): SeatRequest => $this->world->ask($extra[0], 'ada'), ['%max%' => 10]);

        $this->world->seats->decline($request->id, 'driver-0');
        self::assertSame(RequestStatus::Pending, $this->world->ask($extra[0], 'ada')->status(), 'an answer frees a request');
    }

    public function testTheSeatsAreGivenOnceUnderTheCount(): void
    {
        $ride = $this->world->ride();
        $ada = $this->world->ask($ride, 'ada', 2);
        $bob = $this->world->ask($ride, 'bob', 1);
        $eve = $this->world->ask($ride, 'eve', 1);
        $this->world->dispatcher->flush();

        $this->world->seats->accept($ada->id, 'driver');
        self::assertEquals([new SeatAccepted(World::EVENT, $ride->id, $ada->id, 'ada')], $this->world->dispatcher->flush());
        $this->world->seats->accept($bob->id, 'driver');

        self::assertRefused(Refusal::NotEnoughSeats, fn () => $this->world->seats->accept($eve->id, 'driver'));
        self::assertRefused(Refusal::NotPending, fn () => $this->world->seats->accept($ada->id, 'driver'));
        self::assertRefused(Refusal::NotEnoughSeats, fn (): SeatRequest => $this->world->ask($ride, 'zoe'));

        $this->world->seats->decline($bob->id, 'driver');
        $this->world->seats->accept($eve->id, 'driver');
        self::assertSame(RequestStatus::Accepted, $this->world->stored($eve)->status());
    }

    public function testBeingAcceptedDropsTheOtherRequestsAndTheWaitOfThatDirectionOnly(): void
    {
        [$there, $back] = $this->world->bothWays();
        $other = $this->world->ride('other');
        $third = $this->world->ride('third');
        $fourth = $this->world->ride('fourth');
        $this->propose($third, 'ada');
        $this->world->waiting->join(World::EVENT, Direction::FromEvent, 'ada', new Area('Verdun'));
        $this->world->waiting->join(World::EVENT, Direction::ToEvent, 'bob', new Area('Verdun'));

        $kept = $this->world->ask($back, 'ada');
        $this->world->ask($other, 'ada');
        $declined = $this->world->ask($fourth, 'ada');
        $this->world->seats->decline($declined->id, 'fourth');
        $request = $this->world->ask($there, 'ada');

        $this->world->seats->accept($request->id, 'driver');

        $left = array_map(static fn (SeatRequest $one): string => $one->id, $this->world->repository->requestsOf('ada', World::EVENT));
        self::assertEqualsCanonicalizing([$kept->id, $declined->id, $request->id], $left);
        self::assertSame([Direction::FromEvent], array_map(static fn (WaitingPassenger $one): Direction => $one->direction, $this->world->repository->waitingOf('ada')));
        self::assertCount(1, $this->world->repository->waitingOf('bob'));
    }

    public function testOneRideInEachDirection(): void
    {
        [$there, $back] = $this->world->bothWays();
        $other = $this->world->ride('other');
        $this->world->accepted($there, 'ada');

        self::assertRefused(Refusal::AlreadyPlaced, fn (): SeatRequest => $this->world->ask($other, 'ada'));
        self::assertSame(RequestStatus::Pending, $this->world->ask($back, 'ada')->status());
    }

    public function testARequestLeftBehindIsNotAcceptedInASecondRide(): void
    {
        $ride = $this->world->ride();
        $other = $this->world->ride('other');
        $request = $this->world->ask($other, 'ada');
        // As an acceptance written by an application of its own would leave it.
        $this->world->entityManager->getConnection()->insert('phil_carpool_request', ['id' => '01963a1e-0000-7000-8000-000000000001', 'event_id' => World::EVENT, 'ride_id' => $ride->id, 'passenger' => 'ada', 'passenger_key' => hash('sha256', 'ada'), 'seats' => 1, 'status' => 'accepted', 'asked_at' => '2027-03-20 12:00:00']);

        self::assertRefused(Refusal::AlreadyPlaced, fn () => $this->world->seats->accept($request->id, 'other'));
    }

    private function assertNoAnswer(string $request, string $member): void
    {
        self::assertNotFound('request', fn () => $this->world->seats->accept($request, $member));
        self::assertNotFound('request', fn () => $this->world->seats->decline($request, $member));
        self::assertNotFound('request', fn () => $this->world->seats->reconsider($request, $member));
    }

    public function testOnlyTheDriverAnswers(): void
    {
        $ride = $this->world->ride();
        $request = $this->world->ask($ride, 'ada');

        foreach (['ada', 'other'] as $stranger) {
            $this->assertNoAnswer($request->id, $stranger);
        }

        self::assertNotFound('request', fn () => $this->world->seats->accept('none', 'driver'));
        $this->world->travel('2027-04-10 06:30');
        self::assertRefused(Refusal::Departed, fn () => $this->world->seats->accept($request->id, 'driver'));
    }

    public function testTheDriverNeverSeesAProposal(): void
    {
        $ride = $this->world->ride();
        $proposal = $this->propose($ride, 'ada');
        $this->world->dispatcher->flush();

        $this->assertNoAnswer($proposal->id, 'driver');

        $this->world->seats->withdraw($proposal->id, 'ada');
        self::assertSame([], $this->world->dispatcher->flush());
        self::assertSame([1, 1, 0, 1], $this->world->rows());
    }

    public function testAProposalIsConfirmedWithOtherSeats(): void
    {
        $ride = $this->world->ride();
        $proposal = $this->propose($ride, 'ada', 3);
        $this->world->clock->sleep(60);

        $confirmed = $this->world->ask($ride, 'ada', 2);

        self::assertSame([$proposal->id, 2, RequestStatus::Pending, '12:01'], [$confirmed->id, $confirmed->seats(), $confirmed->status(), $confirmed->askedAt()->format('H:i')]);
        self::assertSame([1, 1, 1, 1], $this->world->rows());
        $this->world->seats->accept($proposal->id, 'driver');
        self::assertSame([1, 1, 1, 0], $this->world->rows());
    }

    public function testARefusalFreesTheSeatsAndIsToldOnce(): void
    {
        $ride = $this->world->ride();
        $ada = $this->world->accepted($ride, 'ada', 3);
        $this->world->dispatcher->flush();

        $this->world->seats->decline($ada->id, 'driver');
        self::assertEquals([new SeatDeclined(World::EVENT, $ride->id, $ada->id, 'ada', true)], $this->world->dispatcher->flush());
        self::assertRefused(Refusal::NotPending, fn () => $this->world->seats->decline($ada->id, 'driver'));
        self::assertRefused(Refusal::AlreadyAsked, fn (): SeatRequest => $this->world->ask($ride, 'ada'));
        self::assertNotFound('request', fn () => $this->world->seats->withdraw($ada->id, 'ada'));

        $bob = $this->world->ask($ride, 'bob', 3);
        $this->world->dispatcher->flush();
        $this->world->seats->decline($bob->id, 'driver');
        self::assertEquals([new SeatDeclined(World::EVENT, $ride->id, $bob->id, 'bob', false)], $this->world->dispatcher->flush());
    }

    public function testTheDriverUndoesTheirRefusal(): void
    {
        $ride = $this->world->ride();
        $request = $this->world->ask($ride, 'ada');
        self::assertRefused(Refusal::NotDeclined, fn () => $this->world->seats->reconsider($request->id, 'driver'));
        $this->world->seats->decline($request->id, 'driver');
        $this->world->dispatcher->flush();

        $this->world->seats->reconsider($request->id, 'driver');

        self::assertSame(RequestStatus::Pending, $this->world->stored($request)->status());
        self::assertSame([], $this->world->dispatcher->events, 'nothing is given yet');
        $this->world->seats->accept($request->id, 'driver');
        self::assertRefused(Refusal::NotDeclined, fn () => $this->world->seats->reconsider($request->id, 'driver'));
    }

    public function testARefusalIsNotUndoneOnceTheRideLeftOrThePassengerHasAPlace(): void
    {
        $ride = $this->world->ride();
        $request = $this->world->ask($ride, 'ada');
        $this->world->seats->decline($request->id, 'driver');
        $elsewhere = $this->world->accepted($this->world->ride('other'), 'ada');

        self::assertRefused(Refusal::AlreadyPlaced, fn () => $this->world->seats->reconsider($request->id, 'driver'));
        $this->world->seats->withdraw($elsewhere->id, 'ada');
        $this->world->travel('2027-04-10 06:30');
        self::assertRefused(Refusal::Departed, fn () => $this->world->seats->reconsider($request->id, 'driver'));
        self::assertSame(RequestStatus::Declined, $this->world->stored($request)->status());
    }

    public function testAPassengerTakesTheirOwnRequestBack(): void
    {
        $ride = $this->world->ride();
        $pending = $this->world->ask($ride, 'ada');
        $accepted = $this->world->accepted($ride, 'bob');
        $this->world->dispatcher->flush();

        self::assertNotFound('request', fn () => $this->world->seats->withdraw($pending->id, 'bob'));
        $this->world->seats->withdraw($pending->id, 'ada');
        $this->world->seats->withdraw($accepted->id, 'bob');

        self::assertEquals([new SeatWithdrawn(World::EVENT, $ride->id, $pending->id, 'driver', false), new SeatWithdrawn(World::EVENT, $ride->id, $accepted->id, 'driver', true)], $this->world->dispatcher->flush());
        self::assertSame([1, 1, 0, 0], $this->world->rows());
        self::assertSame(RequestStatus::Pending, $this->world->ask($ride, 'ada')->status(), 'someone who withdrew may ask again');
    }

    public function testForgettingTellsNobody(): void
    {
        $request = $this->world->accepted($this->world->ride(), 'ada');
        $this->world->dispatcher->flush();

        $this->world->seats->forget($request->id);

        self::assertSame([[], [1, 1, 0, 0]], [$this->world->dispatcher->events, $this->world->rows()]);
        self::assertNotFound('request', fn () => $this->world->seats->forget($request->id));
    }

    public function testMembersKeptApartFindNoRide(): void
    {
        $ride = $this->world->ride();
        $this->world->meetings->between('driver', 'ada');
        $this->world->meetings->between('bob', 'eve');
        $this->world->accepted($ride, 'bob');

        self::assertNotFound('ride', fn (): SeatRequest => $this->world->ask($ride, 'ada'));
        self::assertNotFound('ride', fn (): SeatRequest => $this->world->ask($ride, 'eve'));
        $this->world->travel('2027-04-10 06:30');
        self::assertNotFound('ride', fn (): SeatRequest => $this->world->ask($ride, 'ada'));
    }

    public function testTwoPeopleWhoBlockedEachOtherAreNotAcceptedTogether(): void
    {
        $ride = $this->world->ride();
        $ada = $this->world->ask($ride, 'ada');
        $bob = $this->world->ask($ride, 'bob');
        $eve = $this->world->ask($ride, 'eve');
        $this->world->meetings->between('bob', 'ada');
        $this->world->seats->accept($ada->id, 'driver');

        self::assertRefused(Refusal::AcceptanceUnavailable, fn () => $this->world->seats->accept($bob->id, 'driver'));
        self::assertSame(RequestStatus::Pending, $this->world->stored($bob)->status());

        $this->world->meetings->between('driver', 'eve');
        self::assertRefused(Refusal::AcceptanceUnavailable, fn () => $this->world->seats->accept($eve->id, 'driver'));

        // A block made after the acceptance: the answer is given, whatever the block.
        $this->world->meetings->between('driver', 'ada');
        self::assertRefused(Refusal::NotPending, fn () => $this->world->seats->accept($ada->id, 'driver'));
    }

    public function testWithoutADispatcherNorBlocks(): void
    {
        $seats = new Seats($this->world->repository, $this->world->clock);
        $ride = $this->world->ride();

        $request = $seats->ask($ride->id, 'ada')[0];
        self::assertSame(1, $request->seats());
        $seats->accept($request->id, 'driver');
        $seats->decline($request->id, 'driver');
        $seats->reconsider($request->id, 'driver');
        $seats->withdraw($request->id, 'ada');

        self::assertSame([1, 1, 0, 0], $this->world->rows());
    }

    public function testWhoIsAboard(): void
    {
        $ride = $this->world->ride();
        $this->world->ask($ride, 'eve');
        $this->world->accepted($ride, 'ada', 2);

        $requests = $this->world->repository->requestsFor([$ride->id])[$ride->id];

        self::assertSame(['driver', 'ada'], Seats::aboard($ride, $requests));
        self::assertSame(1, Seats::left($ride, $requests));
    }

    public function testAnIdentifierThatIsNotOneIsRefusedBeforeAnythingIsAsked(): void
    {
        $ride = $this->world->ride();

        self::assertRefused(Refusal::Identifier, fn (): SeatRequest => $this->world->ask($ride, ''));
        self::assertSame([], $this->world->meetings->asked);
    }

    public function testWhatIsDeletedWhileTheLockIsAwaitedIsNotFound(): void
    {
        $ride = $this->world->ride();
        $event = $this->world->event();
        $request = $this->world->ask($ride, 'ada');
        $seats = function (array $rides, array $requests) use ($event): Seats {
            $repository = self::createStub(CarpoolRepository::class);
            $repository->method('ride')->willReturnOnConsecutiveCalls(...$rides);
            $repository->method('request')->willReturnOnConsecutiveCalls(...$requests);
            $repository->method('lock')->willReturnCallback(static fn (string $id, Closure $work): mixed => $work($event));

            return new Seats($repository, $this->world->clock);
        };

        self::assertNotFound('ride', static fn (): array => $seats([$ride, null], [])->ask($ride->id, 'bob'));
        self::assertNotFound('request', static fn () => $seats([], [$request, null])->accept($request->id, 'driver'));
        self::assertNotFound('ride', static fn () => $seats([null], [$request, $request])->accept($request->id, 'driver'));
    }
}
