<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Application;

use Override;
use Phil\CarpoolBundle\Application\WaitingList;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Enum\Refusal;
use Phil\CarpoolBundle\Domain\Enum\RequestStatus;
use Phil\CarpoolBundle\Domain\Event\PassengerWaiting;
use Phil\CarpoolBundle\Domain\Event\SeatProposed;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Domain\Model\SeatRequest;
use Phil\CarpoolBundle\Domain\Model\WaitingPassenger;
use Phil\CarpoolBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\CarpoolBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\CarpoolBundle\Application')]
#[CoversNamespace('Phil\CarpoolBundle\Domain')]
#[CoversNamespace('Phil\CarpoolBundle\Infrastructure\Doctrine')]
final class WaitingListTest extends TestCase
{
    use AssertsRefusal;

    private World $world;

    #[Override]
    protected function setUp(): void
    {
        $this->world = new World();
        $this->world->event();
    }

    private function join(string $member = 'ada', Direction $direction = Direction::ToEvent, int $seats = 1, string $area = 'Verdun', string $event = World::EVENT): WaitingPassenger
    {
        return $this->world->waiting->join($event, $direction, $member, new Area($area), $seats);
    }

    public function testSomeoneJoinsOncePerDirection(): void
    {
        $waiting = $this->join();
        self::assertEquals([new PassengerWaiting(World::EVENT, $waiting->id)], $this->world->dispatcher->flush());

        $again = $this->join(seats: 2, area: 'Rosemont');
        self::assertSame([$waiting->id, 'Rosemont', 2], [$again->id, $again->area()->label(), $again->seats()]);
        self::assertSame([], $this->world->dispatcher->events, 'told once');

        $this->join(direction: Direction::FromEvent);
        self::assertSame([1, 0, 0, 2], $this->world->rows());
        self::assertSame(1, $this->world->waiting->join(World::EVENT, Direction::ToEvent, 'bob', new Area('Verdun'))->seats());
        self::assertNotFound('event', fn (): WaitingPassenger => $this->join(event: 'autumn'));
    }

    public function testNobodyWaitsForARideThatNoLongerLeaves(): void
    {
        $this->world->travel('2027-04-11 17:59:59');
        $this->join();
        $this->world->travel('2027-04-11 18:00');

        self::assertRefused(Refusal::WaitingClosed, fn (): WaitingPassenger => $this->join('bob'));
        self::assertSame('bob', $this->join('bob', Direction::FromEvent)->member);
    }

    public function testSomeonePlacedDoesNotWaitInThatDirection(): void
    {
        $ride = $this->world->ride();
        $request = $this->world->ask($ride, 'ada');
        $this->join();
        $this->world->seats->accept($request->id, 'driver');

        self::assertRefused(Refusal::AlreadyPlaced, fn (): WaitingPassenger => $this->join());
        self::assertSame(Direction::FromEvent, $this->join(direction: Direction::FromEvent)->direction);
    }

    public function testAThousandPeopleWaitAtMost(): void
    {
        $this->join();
        $connection = $this->world->entityManager->getConnection();
        /** @var array<string, mixed> $row */
        $row = $connection->fetchAssociative('SELECT * FROM phil_carpool_waiting');

        for ($i = 0; $i < 998; ++$i) {
            $connection->insert('phil_carpool_waiting', ['id' => \sprintf('00000000-0000-7000-8000-%012d', $i), 'member_key' => 'other-'.$i] + $row);
        }

        $this->join('bob', Direction::FromEvent);
        self::assertRefused(Refusal::WaitingFull, fn (): WaitingPassenger => $this->join('eve'));
        self::assertSame(2, $this->join(seats: 2)->seats(), 'someone on it still changes their line');
        self::assertSame([1000, 999, 1], [$this->world->repository->countWaiting(World::EVENT), $this->world->repository->countWaiting(World::EVENT, Direction::ToEvent), $this->world->repository->countWaiting(World::EVENT, Direction::FromEvent)]);
    }

    public function testLeavingDropsTheProposalsOfThatDirectionOnly(): void
    {
        [$there, $back] = $this->world->bothWays();
        $other = $this->world->ride('other');
        $kept = $this->world->waiting->propose(World::EVENT, $this->join(direction: Direction::FromEvent)->id, $back->id);
        $this->world->waiting->propose(World::EVENT, $this->join()->id, $there->id);
        $asked = $this->world->ask($other, 'ada');

        self::assertTrue($this->world->waiting->leave(World::EVENT, Direction::ToEvent, 'ada'));
        self::assertEqualsCanonicalizing([$kept->id, $asked->id], array_map(static fn (SeatRequest $one): string => $one->id, $this->world->repository->requestsOf('ada')));
        self::assertSame([1, 3, 2, 1], $this->world->rows());
        self::assertFalse($this->world->waiting->leave(World::EVENT, Direction::ToEvent, 'ada'));
        self::assertNotFound('event', fn (): bool => $this->world->waiting->leave('autumn', Direction::ToEvent, 'ada'));
    }

    public function testAPlaceIsProposed(): void
    {
        $ride = $this->world->ride();
        $waiting = $this->join(seats: 3);
        $this->world->dispatcher->flush();

        $proposal = $this->world->waiting->propose(World::EVENT, $waiting->id, $ride->id);

        self::assertSame(['ada', 3, RequestStatus::Proposed], [$proposal->passenger, $proposal->seats(), $this->world->stored($proposal)->status()]);
        self::assertEquals([new SeatProposed(World::EVENT, $ride->id, $proposal->id, 'ada')], $this->world->dispatcher->flush());
        self::assertSame([1, 1, 1, 1], $this->world->rows());
    }

    public function testEveryReasonNotToProposeReadsTheSame(): void
    {
        $ride = $this->world->ride();
        $this->world->accepted($ride, 'bob');
        $asked = $this->join('asked');
        $this->world->ask($ride, 'asked');
        $declined = $this->join('declined');
        $this->world->seats->decline($this->world->ask($ride, 'declined')->id, 'driver');
        $blocked = $this->join('blocked');
        $this->world->meetings->between('blocked', 'bob');
        $driver = $this->join('driver');

        foreach ([$asked, $declined, $blocked, $driver] as $waiting) {
            self::assertRefused(Refusal::ProposalUnavailable, fn (): SeatRequest => $this->world->waiting->propose(World::EVENT, $waiting->id, $ride->id));
        }
    }

    public function testARideFullOrGoneIsNotProposed(): void
    {
        $ride = $this->world->ride();
        $waiting = $this->join(seats: 4);
        self::assertRefused(Refusal::NotEnoughSeats, fn (): SeatRequest => $this->world->waiting->propose(World::EVENT, $waiting->id, $ride->id));

        $this->join(seats: 1);
        $this->world->travel('2027-04-10 06:30');
        self::assertRefused(Refusal::Departed, fn (): SeatRequest => $this->world->waiting->propose(World::EVENT, $waiting->id, $ride->id));
    }

    public function testAProposalStaysWithinTheEventAndTheDirection(): void
    {
        [$there, $back] = $this->world->bothWays();
        $waiting = $this->join();
        $this->world->event('autumn');
        $elsewhere = $this->world->ride(event: 'autumn');
        $stranger = $this->join('bob', event: 'autumn');

        self::assertNotFound('person waiting', fn (): SeatRequest => $this->world->waiting->propose(World::EVENT, $stranger->id, $there->id));
        self::assertNotFound('person waiting', fn (): SeatRequest => $this->world->waiting->propose(World::EVENT, 'none', $there->id));

        foreach ([$back->id, $elsewhere->id, 'none'] as $ride) {
            self::assertNotFound('ride', fn (): SeatRequest => $this->world->waiting->propose(World::EVENT, $waiting->id, $ride));
        }
    }

    public function testWithoutADispatcherNorBlocks(): void
    {
        $list = new WaitingList($this->world->repository, $this->world->clock);
        $waiting = $list->join(World::EVENT, Direction::ToEvent, 'ada', new Area('Verdun'));

        self::assertSame(RequestStatus::Proposed, $list->propose(World::EVENT, $waiting->id, $this->world->ride()->id)->status());
    }
}
