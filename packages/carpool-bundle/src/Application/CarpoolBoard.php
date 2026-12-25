<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Application;

use Phil\CarpoolBundle\Application\Contract\MemberDirectory;
use Phil\CarpoolBundle\Application\Contract\MemberMeetings;
use Phil\CarpoolBundle\Application\Contract\MessageLinks;
use Phil\CarpoolBundle\Application\View\MyCarpool;
use Phil\CarpoolBundle\Application\View\MySeat;
use Phil\CarpoolBundle\Application\View\RequestLine;
use Phil\CarpoolBundle\Application\View\RideCard;
use Phil\CarpoolBundle\Application\View\RidePage;
use Phil\CarpoolBundle\Application\View\RideView;
use Phil\CarpoolBundle\Application\View\TeamView;
use Phil\CarpoolBundle\Application\View\WaitingLine;
use Phil\CarpoolBundle\Domain\Contract\CarpoolRepository;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Enum\RequestStatus;
use Phil\CarpoolBundle\Domain\Exception\NotFound;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Domain\Model\CarpoolEvent;
use Phil\CarpoolBundle\Domain\Model\Ride;
use Phil\CarpoolBundle\Domain\Model\SeatRequest;
use Phil\CarpoolBundle\Domain\Model\WaitingPassenger;
use Psr\Clock\ClockInterface;

/**
 * What each reader sees of the carpool of an event: a participant, a driver, a passenger, the team. The views carry
 * only what their reader is to know.
 */
final readonly class CarpoolBoard
{
    public const int RIDES_PER_PAGE = 20;

    public const int WAITING_PER_PAGE = 25;

    /** The most rides proposed for one person waiting. */
    public const int SUGGESTIONS = 20;

    public function __construct(
        private CarpoolRepository $repository,
        private ClockInterface $clock,
        private ?MemberDirectory $directory = null,
        private ?MemberMeetings $meetings = null,
        private ?MessageLinks $links = null,
    ) {
    }

    /**
     * The rides still to leave with enough seats, the first to leave first, or the nearest of an area first. The rides
     * of the people the viewer is kept apart from are left out.
     */
    public function search(CarpoolEvent $event, string $viewer, Direction $direction, int $seats = 1, ?Area $near = null, int $page = 1): RidePage
    {
        $rides = $this->toLeave($event, $direction);
        $requests = $this->requests($rides);
        $rides = array_filter($rides, static fn (Ride $ride): bool => Seats::left($ride, $requests[$ride->id] ?? []) >= max(1, $seats) || self::concerns($ride, $requests[$ride->id] ?? [], $viewer));
        $rides = $this->allowed($rides, $requests, $viewer);

        if ($near instanceof Area) {
            $rides = $this->nearest($rides, $near);
        }

        $total = \count($rides);
        $pages = max(1, (int) ceil($total / self::RIDES_PER_PAGE));
        $page = max(1, min($page, $pages));

        return new RidePage($this->cards($event, \array_slice($rides, ($page - 1) * self::RIDES_PER_PAGE, self::RIDES_PER_PAGE), $requests, $viewer, $near), $page, $pages, $total);
    }

    /**
     * @throws NotFound when the event has no such ride, or none the viewer may see
     */
    public function ride(CarpoolEvent $event, string $ride, string $viewer): RideView
    {
        $found = $this->repository->ride($ride);

        if (!$found instanceof Ride || $found->event !== $event->id) {
            throw NotFound::of('ride');
        }

        $requests = $this->requests([$found]);
        $about = $requests[$found->id] ?? [];
        $own = self::requestOf($about, $viewer);
        $aboard = $found->isDrivenBy($viewer) || true === $own?->is(RequestStatus::Accepted);
        $open = !$found->hasLeftAt($this->clock->now());

        if (!$aboard && (!$open || [] === $this->allowed([$found], $requests, $viewer))) {
            throw NotFound::of('ride');
        }

        return new RideView(
            $this->cards($event, [$found], $requests, $viewer)[0],
            $found->seats() - Seats::left($found, $about),
            $aboard ? $found->meetingPoint() : null,
            $own?->id,
            $own?->seats(),
            $found->isDrivenBy($viewer) ? $this->lines($about) : [],
            $found->isDrivenBy($viewer) ? null : $this->links?->to($found->driver),
            $this->otherWay($found, $viewer),
            $open,
            $found->isDrivenBy($viewer) ? $this->repository->countWaiting($event->id, $found->direction) : null,
        );
    }

    /**
     * What a member drives, asked for and waits for at an event.
     */
    public function mine(CarpoolEvent $event, string $member): MyCarpool
    {
        $rides = $this->repository->ridesOf($member, $event->id);
        $asked = $this->repository->requestsOf($member, $event->id);
        $others = $this->repository->ridesAskedBy($member, $event->id);
        $requests = $this->requests([...$rides, ...$others]);
        $cards = array_column($this->cards($event, $others, $requests, $member), null, 'id');
        $seats = [];

        foreach ($asked as $request) {
            if (isset($cards[$request->ride])) {
                $seats[] = new MySeat($request->id, $request->seats(), $cards[$request->ride]);
            }
        }

        $toAnswer = [];

        foreach ($rides as $ride) {
            $toAnswer[$ride->id] = \count(array_filter($requests[$ride->id] ?? [], static fn (SeatRequest $request): bool => $request->is(RequestStatus::Pending)));
        }

        return new MyCarpool(
            $this->cards($event, $rides, $requests, $member),
            $toAnswer,
            $seats,
            array_map(static fn (WaitingPassenger $waiting): WaitingLine => new WaitingLine($waiting->id, $waiting->direction, null, $waiting->area()->label(), $waiting->seats(), $waiting->since()->setTimezone($event->timezone())), $this->repository->waitingOf($member, $event->id)),
        );
    }

    /**
     * Who waits, with the rides to propose to each. For the team of the event only.
     *
     * @param string $viewer the member of the team who reads
     */
    public function team(CarpoolEvent $event, string $viewer, int $page = 1): TeamView
    {
        $rides = $this->toLeave($event);
        $requests = $this->requests($rides);
        $waiting = $this->repository->waiting($event->id);
        $total = \count($waiting);
        $pages = max(1, (int) ceil($total / self::WAITING_PER_PAGE));
        $page = max(1, min($page, $pages));
        $shown = \array_slice($waiting, ($page - 1) * self::WAITING_PER_PAGE, self::WAITING_PER_PAGE);
        $names = $this->names(array_map(static fn (WaitingPassenger $one): string => $one->member, $shown));
        $drivers = $this->drivers($rides);
        $lines = array_map(fn (WaitingPassenger $one): WaitingLine => new WaitingLine(
            $one->id,
            $one->direction,
            $names[$one->member] ?? null,
            $one->area()->label(),
            $one->seats(),
            $one->since()->setTimezone($event->timezone()),
            $this->links?->to($one->member),
            $this->suggestions($event, $rides, $requests, $one, $viewer, $drivers),
        ), $shown);

        return new TeamView($lines, $page, $pages, $total, $this->cards($event, $rides, $requests, $viewer, names: $drivers));
    }

    /**
     * @param list<Ride>                       $rides
     * @param array<string, list<SeatRequest>> $requests
     * @param array<string, string>            $drivers
     *
     * @return list<RideCard>
     */
    private function suggestions(CarpoolEvent $event, array $rides, array $requests, WaitingPassenger $waiting, string $viewer, array $drivers): array
    {
        $fitting = array_filter($rides, static fn (Ride $ride): bool => $ride->direction === $waiting->direction
            && !$ride->isDrivenBy($waiting->member)
            && !self::requestOf($requests[$ride->id] ?? [], $waiting->member) instanceof SeatRequest
            && Seats::left($ride, $requests[$ride->id] ?? []) >= $waiting->seats());

        return $this->cards($event, \array_slice($this->nearest($fitting, $waiting->area()), 0, self::SUGGESTIONS), $requests, $viewer, $waiting->area(), $drivers);
    }

    /**
     * @return list<Ride>
     */
    private function toLeave(CarpoolEvent $event, ?Direction $direction = null): array
    {
        $now = $this->clock->now();

        return array_values(array_filter($this->repository->rides($event->id, $direction), static fn (Ride $ride): bool => !$ride->hasLeftAt($now)));
    }

    /**
     * @param list<Ride> $rides
     *
     * @return array<string, list<SeatRequest>>
     */
    private function requests(array $rides): array
    {
        return $this->repository->requestsFor(array_map(static fn (Ride $ride): string => $ride->id, $rides));
    }

    /**
     * Leaves out the rides that hold someone the viewer is kept apart from, those the viewer drives or has a seat in
     * excepted.
     *
     * @param array<int, Ride>                 $rides
     * @param array<string, list<SeatRequest>> $requests
     *
     * @return array<int, Ride>
     */
    private function allowed(array $rides, array $requests, string $viewer): array
    {
        if (!$this->meetings instanceof MemberMeetings) {
            return $rides;
        }

        $aboard = [];

        foreach ($rides as $ride) {
            foreach (Seats::aboard($ride, $requests[$ride->id] ?? []) as $member) {
                $aboard[$ride->id][] = $member;
            }
        }

        $others = array_values(array_unique(array_filter(array_merge(...array_values($aboard)), static fn (string $member): bool => $member !== $viewer)));
        $apart = [] === $others ? [] : $this->meetings->keptApart($viewer, $others);

        return array_filter($rides, static fn (Ride $ride): bool => \in_array($viewer, $aboard[$ride->id] ?? [], true) || [] === array_intersect($aboard[$ride->id] ?? [], $apart));
    }

    /**
     * The nearest first; a ride whose area holds the name searched counts as there, and one whose place is unknown
     * comes last.
     *
     * @param array<int, Ride> $rides
     *
     * @return list<Ride>
     */
    private function nearest(array $rides, Area $near): array
    {
        $away = [];

        foreach ($rides as $ride) {
            $away[$ride->id] = false !== mb_stripos($ride->area()->label(), $near->label()) ? 0 : $ride->area()->kilometersTo($near) ?? \PHP_INT_MAX;
        }

        usort($rides, static fn (Ride $one, Ride $other): int => $away[$one->id] <=> $away[$other->id]);

        return $rides;
    }

    /**
     * @param list<Ride>                       $rides
     * @param array<string, list<SeatRequest>> $requests
     * @param array<string, string>|null       $names    the names of the drivers, when they are read already
     *
     * @return list<RideCard>
     */
    private function cards(CarpoolEvent $event, array $rides, array $requests, string $viewer, ?Area $near = null, ?array $names = null): array
    {
        $names ??= $this->drivers($rides);
        $timezone = $event->timezone();

        return array_map(static fn (Ride $ride): RideCard => new RideCard(
            $ride->id,
            $ride->direction,
            $ride->departsAt($timezone),
            $ride->area()->label(),
            $ride->kilometers(),
            Seats::left($ride, $requests[$ride->id] ?? []),
            $ride->contribution(),
            $ride->features(),
            $names[$ride->driver] ?? null,
            $near instanceof Area ? $ride->area()->kilometersTo($near) : null,
            $ride->isDrivenBy($viewer),
            self::requestOf($requests[$ride->id] ?? [], $viewer)?->status(),
        ), $rides);
    }

    /**
     * @param list<SeatRequest> $requests
     *
     * @return list<RequestLine>
     */
    private function lines(array $requests): array
    {
        $shown = array_values(array_filter($requests, static fn (SeatRequest $request): bool => !$request->is(RequestStatus::Proposed)));
        $names = $this->names(array_map(static fn (SeatRequest $request): string => $request->passenger, $shown));

        return array_map(fn (SeatRequest $request): RequestLine => new RequestLine($request->id, $names[$request->passenger] ?? null, $request->seats(), $request->status(), $this->links?->to($request->passenger)), $shown);
    }

    /**
     * @param list<Ride> $rides
     *
     * @return array<string, string>
     */
    private function drivers(array $rides): array
    {
        return $this->names(array_map(static fn (Ride $ride): string => $ride->driver, $rides));
    }

    private function otherWay(Ride $ride, string $viewer): ?string
    {
        $other = null === $ride->other() ? null : $this->repository->ride($ride->other());

        if (!$other instanceof Ride || $other->hasLeftAt($this->clock->now())) {
            return null;
        }

        return [] === $this->allowed([$other], $this->requests([$other]), $viewer) ? null : $other->id;
    }

    /**
     * @param list<string> $members
     *
     * @return array<string, string>
     */
    private function names(array $members): array
    {
        return [] === $members ? [] : $this->directory?->names(array_values(array_unique($members))) ?? [];
    }

    /**
     * @param list<SeatRequest> $requests
     */
    private static function requestOf(array $requests, string $member): ?SeatRequest
    {
        return array_find($requests, static fn (SeatRequest $request): bool => $request->isAskedBy($member));
    }

    /**
     * @param list<SeatRequest> $requests
     */
    private static function concerns(Ride $ride, array $requests, string $viewer): bool
    {
        return $ride->isDrivenBy($viewer) || self::requestOf($requests, $viewer) instanceof SeatRequest;
    }
}
