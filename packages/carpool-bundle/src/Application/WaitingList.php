<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Application;

use Phil\CarpoolBundle\Application\Contract\MemberMeetings;
use Phil\CarpoolBundle\Domain\Contract\CarpoolRepository;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Enum\Refusal;
use Phil\CarpoolBundle\Domain\Enum\RequestStatus;
use Phil\CarpoolBundle\Domain\Event\PassengerWaiting;
use Phil\CarpoolBundle\Domain\Event\SeatProposed;
use Phil\CarpoolBundle\Domain\Exception\InputRefused;
use Phil\CarpoolBundle\Domain\Exception\NotFound;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Domain\Model\CarpoolEvent;
use Phil\CarpoolBundle\Domain\Model\Ride;
use Phil\CarpoolBundle\Domain\Model\SeatRequest;
use Phil\CarpoolBundle\Domain\Model\WaitingPassenger;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Uuid;

/**
 * The passengers without a ride. A member puts themselves on the list and leaves it when they want; the team of the
 * event reads it and proposes places. A driver who accepts them takes them off it: see `Seats::accept()`.
 */
final readonly class WaitingList
{
    /** The most people waiting at an event, both directions together. */
    public const int MAX_PER_EVENT = 1000;

    public function __construct(
        private CarpoolRepository $repository,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $dispatcher = null,
        private ?MemberMeetings $meetings = null,
    ) {
    }

    /**
     * Puts a member on the list for a direction, or changes where they wait and how many seats they need.
     *
     * @throws NotFound     when there is no such event
     * @throws InputRefused when no ride leaves anymore, or the member has a place already
     */
    public function join(string $event, Direction $direction, string $member, Area $area, int $seats = 1): WaitingPassenger
    {
        [$waiting, $joined] = $this->repository->lock($event, function (CarpoolEvent $locked) use ($direction, $member, $area, $seats): array {
            if ($locked->departures($direction)[1] <= $this->clock->now()) {
                throw InputRefused::because(Refusal::WaitingClosed);
            }

            if (array_any($this->repository->requestsOf($member, $locked->id, $direction), static fn (SeatRequest $one): bool => $one->is(RequestStatus::Accepted))) {
                throw InputRefused::because(Refusal::AlreadyPlaced);
            }

            $waiting = $this->of($locked->id, $direction, $member);

            if ($waiting instanceof WaitingPassenger) {
                $waiting->change($area, $seats);

                return [$waiting, false];
            }

            if ($this->repository->countWaiting($locked->id) >= self::MAX_PER_EVENT) {
                throw InputRefused::because(Refusal::WaitingFull);
            }

            $waiting = new WaitingPassenger(Uuid::v7()->toRfc4122(), $locked->id, $direction, $member, $area, $seats, $this->clock->now());
            $this->repository->add($waiting);

            return [$waiting, true];
        });

        if ($joined) {
            $this->dispatcher?->dispatch(new PassengerWaiting($waiting->event, $waiting->id));
        }

        return $waiting;
    }

    /**
     * Takes a member off the list, with the proposals they have not answered in that direction.
     *
     * @throws NotFound when there is no such event
     */
    public function leave(string $event, Direction $direction, string $member): bool
    {
        return $this->repository->lock($event, function (CarpoolEvent $locked) use ($direction, $member): bool {
            $proposals = array_filter($this->repository->requestsOf($member, $locked->id, $direction), static fn (SeatRequest $one): bool => $one->is(RequestStatus::Proposed));
            $waiting = $this->of($locked->id, $direction, $member);

            if (!$waiting instanceof WaitingPassenger) {
                return false;
            }

            foreach ([$waiting, ...$proposals] as $entity) {
                $this->repository->remove($entity);
            }

            return true;
        });
    }

    /**
     * Proposes to someone waiting the seats they need in a ride. They answer first, then the driver does: until then,
     * the driver sees nothing.
     *
     * @throws NotFound     when the event has no such person waiting, or no such ride
     * @throws InputRefused when the place cannot be proposed; which of the reasons is never said, since one is a block
     *                      between two members
     */
    public function propose(string $event, string $waiting, string $ride): SeatRequest
    {
        $proposal = $this->repository->lock($event, function (CarpoolEvent $locked) use ($waiting, $ride): SeatRequest {
            $person = $this->repository->waitingPassenger($waiting);
            $chosen = $this->repository->ride($ride);

            if (!$person instanceof WaitingPassenger || $person->event !== $locked->id) {
                throw NotFound::of('person waiting');
            }

            if (!$chosen instanceof Ride || $chosen->event !== $locked->id || $chosen->direction !== $person->direction) {
                throw NotFound::of('ride');
            }

            $requests = $this->repository->requestsFor([$chosen->id])[$chosen->id] ?? [];

            if ($chosen->hasLeftAt($this->clock->now())) {
                throw InputRefused::because(Refusal::Departed);
            }

            if ($person->seats() > Seats::left($chosen, $requests)) {
                throw InputRefused::because(Refusal::NotEnoughSeats);
            }

            if ($chosen->isDrivenBy($person->member)
                || array_any($requests, static fn (SeatRequest $one): bool => $one->isAskedBy($person->member))
                || [] !== ($this->meetings?->keptApart($person->member, Seats::aboard($chosen, $requests)) ?? [])) {
                throw InputRefused::because(Refusal::ProposalUnavailable);
            }

            $proposal = new SeatRequest(Uuid::v7()->toRfc4122(), $chosen, $person->member, $person->seats(), $this->clock->now(), proposed: true);
            $this->repository->add($proposal);

            return $proposal;
        });
        $this->dispatcher?->dispatch(new SeatProposed($proposal->event, $proposal->ride, $proposal->id, $proposal->passenger));

        return $proposal;
    }

    private function of(string $event, Direction $direction, string $member): ?WaitingPassenger
    {
        return array_find($this->repository->waitingOf($member, $event), static fn (WaitingPassenger $one): bool => $one->direction === $direction);
    }
}
