<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Application;

use Closure;
use Override;
use Phil\CarpoolBundle\Application\AreaLocator;
use Phil\CarpoolBundle\Application\CarpoolBoard;
use Phil\CarpoolBundle\Application\View\MySeat;
use Phil\CarpoolBundle\Application\View\RequestLine;
use Phil\CarpoolBundle\Application\View\RideCard;
use Phil\CarpoolBundle\Application\View\RidePage;
use Phil\CarpoolBundle\Application\View\RideView;
use Phil\CarpoolBundle\Application\View\TeamView;
use Phil\CarpoolBundle\Application\View\WaitingLine;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Enum\RequestStatus;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Domain\Model\CarpoolEvent;
use Phil\CarpoolBundle\Domain\Model\Ride;
use Phil\CarpoolBundle\Domain\Model\WaitingPassenger;
use Phil\CarpoolBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\CarpoolBundle\Tests\Unit\Fixture\World;
use Phil\Geo\Coordinates;
use Phil\Geo\Exception\GeocodingFailed;
use Phil\Geo\Geocoding\Geocoder;
use Phil\Geo\Geocoding\Place;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\CarpoolBundle\Application')]
#[CoversNamespace('Phil\CarpoolBundle\Domain')]
#[CoversNamespace('Phil\CarpoolBundle\Infrastructure\Doctrine')]
final class CarpoolBoardTest extends TestCase
{
    use AssertsRefusal;

    private World $world;

    private CarpoolEvent $event;

    #[Override]
    protected function setUp(): void
    {
        $this->world = new World();
        $this->event = $this->world->event();
    }

    /**
     * @return list<string>
     */
    private function ids(RidePage $page): array
    {
        return array_map(static fn (RideCard $card): string => $card->id, $page->rides);
    }

    private function view(Ride $ride, string $viewer): RideView
    {
        return $this->world->board->ride($this->event, $ride->id, $viewer);
    }

    public function testACardShowsTheNeighbourhoodAndNeverTheMeetingPoint(): void
    {
        $ride = $this->world->ride();
        $this->world->accepted($ride, 'bob');

        $page = $this->world->board->search($this->event, 'ada', Direction::ToEvent);
        $card = $page->rides[0];

        self::assertSame([1, 1, 1], [$page->page, $page->pages, $page->total]);
        self::assertSame([$ride->id, Direction::ToEvent, '2027-04-10 06:30 America/Toronto', 'Rosemont', 140, 2, '10.00', [], 'Name of driver', null, false, null], [$card->id, $card->direction, $card->departsAt->format('Y-m-d H:i e'), $card->area, $card->kilometers, $card->seatsLeft, $card->contribution->toDecimal(), $card->features, $card->driver, $card->kilometersAway, $card->mine, $card->status]);
        self::assertStringNotContainsString('library', print_r($page, true));
        self::assertStringNotContainsString('bob', print_r($page, true));
        self::assertTrue($this->world->board->search($this->event, 'driver', Direction::ToEvent)->rides[0]->mine);
        self::assertSame(RequestStatus::Accepted, $this->world->board->search($this->event, 'bob', Direction::ToEvent)->rides[0]->status);
    }

    public function testTheSearchKeepsTheRidesWithEnoughSeatsAndThoseOfTheReader(): void
    {
        $late = $this->world->ride(offer: World::offer('2027-04-10 08:00', seats: 1));
        $early = $this->world->ride('other', World::offer('2027-04-10 05:00'));
        $this->world->ride('back', direction: Direction::FromEvent);
        $search = fn (string $viewer, int $seats): array => $this->ids($this->world->board->search($this->event, $viewer, Direction::ToEvent, $seats));

        self::assertSame([$early->id, $late->id], $search('ada', 1));
        self::assertSame([$early->id, $late->id], $search('ada', 0));
        self::assertSame([$early->id], $search('ada', 2));
        self::assertSame([$early->id, $late->id], $search('driver', 2));

        $this->world->accepted($late, 'bob');
        self::assertSame([$early->id], $search('ada', 1));
        self::assertSame([$early->id], $search('ada', 0), 'a full car is never found');
        self::assertSame([$early->id, $late->id], $search('bob', 1));

        $this->world->travel('2027-04-10 05:00');
        self::assertSame([$late->id], $search('bob', 1));
    }

    public function testTheNearestComeFirstThenThoseWhosePlaceIsUnknown(): void
    {
        $unknown = $this->world->ride('a', World::offer('2027-04-10 05:00', area: 'Somewhere'));
        $far = $this->world->ride('b', World::offer('2027-04-10 05:10', area: 'Québec', coordinates: Coordinates::of(46.81, -71.21)));
        $near = $this->world->ride('c', World::offer('2027-04-10 05:20', area: 'Longueuil', coordinates: Coordinates::of(45.53, -73.51)));
        $named = $this->world->ride('d', World::offer('2027-04-10 05:30', area: 'Rosemont, MONTRÉAL'));

        $page = $this->world->board->search($this->event, 'ada', Direction::ToEvent, 1, new Area('montréal', Coordinates::of(45.5, -73.57)));

        self::assertSame([$named->id, $near->id, $far->id, $unknown->id], $this->ids($page));
        self::assertSame([null, 6, 233, null], array_map(static fn (RideCard $card): ?int => $card->kilometersAway, $page->rides));
    }

    public function testThePagesOfTheSearch(): void
    {
        for ($i = 0; $i < 41; ++$i) {
            $this->world->ride('driver-'.$i);
        }

        $page = fn (int $number): array => (static fn (RidePage $page): array => [$page->page, $page->pages, $page->total, \count($page->rides), $page->rides[0]->id])($this->world->board->search($this->event, 'ada', Direction::ToEvent, 1, null, $number));
        $all = array_map(static fn (Ride $ride): string => $ride->id, $this->world->repository->rides(World::EVENT));

        self::assertSame([1, 3, 41, 20, $all[0]], $page(0));
        self::assertSame([1, 3, 41, 20, $all[0]], $page(1));
        self::assertSame([2, 3, 41, 20, $all[20]], $page(2));
        self::assertSame([3, 3, 41, 1, $all[40]], $page(3));
        self::assertSame([3, 3, 41, 1, $all[40]], $page(4));
    }

    public function testNoRideIsOnePage(): void
    {
        self::assertEquals(new RidePage([], 1, 1, 0), $this->world->board->search($this->event, 'ada', Direction::ToEvent));
        self::assertSame([[], []], [$this->world->names->asked, $this->world->meetings->asked]);
    }

    public function testTheMeetingPointIsForTheDriverAndThePassengersAccepted(): void
    {
        $ride = $this->world->ride();
        $pending = $this->world->ask($ride, 'pending');
        $declined = $this->world->ask($ride, 'declined');
        $this->world->seats->decline($declined->id, 'driver');
        $waiting = $this->world->waiting->join(World::EVENT, Direction::ToEvent, 'proposed', new Area('Verdun'), 2);
        $proposal = $this->world->waiting->propose(World::EVENT, $waiting->id, $ride->id);
        $accepted = $this->world->accepted($ride, 'accepted');

        foreach (['stranger' => [null, null], 'pending' => [$pending->id, 1], 'declined' => [$declined->id, 1], 'proposed' => [$proposal->id, 2]] as $viewer => $own) {
            $view = $this->view($ride, $viewer);
            self::assertSame([null, ...$own, [], 1, null, '/write/driver', true], [$view->meetingPoint, $view->request, $view->seatsAsked, $view->requests, $view->seatsTaken, $view->waiting, $view->messages, $view->open]);
            self::assertStringNotContainsString('library', print_r($view, true));
            self::assertStringNotContainsString('accepted', print_r($view, true), 'nobody reads who is on board');
        }

        self::assertSame(['In front of the library', $accepted->id], [$this->view($ride, 'accepted')->meetingPoint, $this->view($ride, 'accepted')->request]);

        $this->world->seats->decline($accepted->id, 'driver');
        self::assertNull($this->view($ride, 'accepted')->meetingPoint);
    }

    public function testTheDriverReadsWhoAsksButNoProposal(): void
    {
        $ride = $this->world->ride();
        $nameless = $this->world->ask($ride, 'nameless');
        $declined = $this->world->ask($ride, 'declined', 2);
        $this->world->seats->decline($declined->id, 'driver');
        $accepted = $this->world->accepted($ride, 'accepted');
        $waiting = $this->world->waiting->join(World::EVENT, Direction::ToEvent, 'proposed', new Area('Verdun'));
        $this->world->waiting->join(World::EVENT, Direction::FromEvent, 'other', new Area('Verdun'));
        $this->world->waiting->propose(World::EVENT, $waiting->id, $ride->id);

        $view = $this->view($ride, 'driver');

        self::assertEquals([
            new RequestLine($nameless->id, null, 1, RequestStatus::Pending, '/write/nameless'),
            new RequestLine($declined->id, 'Name of declined', 2, RequestStatus::Declined, '/write/declined'),
            new RequestLine($accepted->id, 'Name of accepted', 1, RequestStatus::Accepted, '/write/accepted'),
        ], $view->requests);
        self::assertSame([null, null, 'In front of the library'], [$view->messages, $view->request, $view->meetingPoint]);
        self::assertSame(1, $view->waiting, 'how many wait in this direction');
        self::assertStringNotContainsString('Verdun', print_r($view, true));
        self::assertStringNotContainsString('proposed', print_r($view, true));
    }

    public function testARideThatLeftIsForThoseOnBoard(): void
    {
        $ride = $this->world->ride();
        $this->world->ask($ride, 'pending');
        $this->world->accepted($ride, 'accepted');
        $this->world->travel('2027-04-10 06:30');

        self::assertFalse($this->view($ride, 'driver')->open);
        self::assertFalse($this->view($ride, 'accepted')->open);
        self::assertNotFound('ride', fn (): RideView => $this->view($ride, 'pending'));
        self::assertNotFound('ride', fn (): RideView => $this->view($ride, 'stranger'));
    }

    public function testARideOfAnotherEventIsNotFound(): void
    {
        $this->world->event('autumn');
        $ride = $this->world->ride(event: 'autumn');

        self::assertNotFound('ride', fn (): RideView => $this->view($ride, 'driver'));
        self::assertNotFound('ride', fn (): RideView => $this->world->board->ride($this->event, 'none', 'driver'));
    }

    public function testMembersKeptApartDoNotSeeEachOther(): void
    {
        $ride = $this->world->ride();
        $other = $this->world->ride('other', World::offer('2027-04-10 07:00'));
        $this->world->accepted($ride, 'bob');
        $search = fn (string $viewer): array => $this->ids($this->world->board->search($this->event, $viewer, Direction::ToEvent));

        $this->world->meetings->between('ada', 'bob');
        self::assertSame([$other->id], $search('ada'));
        self::assertNotFound('ride', fn (): RideView => $this->view($ride, 'ada'));
        self::assertSame([$ride->id, $other->id], $search('bob'));

        // Those who share the car already keep seeing it.
        $this->world->meetings->between('driver', 'bob');
        self::assertSame([$ride->id, $other->id], $search('bob'));
        self::assertSame([$ride->id, $other->id], $search('driver'));
        self::assertSame('In front of the library', $this->view($ride, 'bob')->meetingPoint);
        $asked = $this->world->meetings->asked;
        self::assertNotContains('driver', array_last($asked) ?? [], 'nobody is compared with themselves');
    }

    public function testTheWayBackIsLinkedWhenTheReaderMaySeeIt(): void
    {
        [$there, $back] = $this->world->bothWays();

        self::assertSame($back->id, $this->view($there, 'ada')->other);
        self::assertSame($there->id, $this->view($back, 'ada')->other);
        self::assertNull($this->view($this->world->ride('single'), 'ada')->other);

        $this->world->accepted($back, 'bob');
        $this->world->meetings->between('ada', 'bob');
        self::assertNull($this->view($there, 'ada')->other);

        $this->world->travel('2027-04-10 06:30');
        self::assertNull($this->view($back, 'eve')->other);
    }

    public function testWhatAMemberHas(): void
    {
        $mine = $this->world->ride('ada');
        $this->world->ask($mine, 'bob');
        $this->world->ask($mine, 'eve');
        $this->world->accepted($mine, 'zoe');

        $quiet = $this->world->ride('ada', World::offer('2027-04-10 08:00'));
        $asked = $this->world->ride();
        $request = $this->world->ask($asked, 'ada', 2);
        $waiting = $this->world->waiting->join(World::EVENT, Direction::FromEvent, 'ada', new Area('Verdun'), 2);

        $carpool = $this->world->board->mine($this->event, 'ada');

        self::assertSame([$mine->id, $quiet->id], array_map(static fn (RideCard $card): string => $card->id, $carpool->rides));
        self::assertSame([$mine->id => 2, $quiet->id => 0], $carpool->toAnswer);
        self::assertSame([[$request->id, 2, $asked->id, RequestStatus::Pending]], array_map(static fn (MySeat $seat): array => [$seat->request, $seat->seats, $seat->ride->id, $seat->ride->status], $carpool->seats));
        self::assertEquals([new WaitingLine($waiting->id, Direction::FromEvent, null, 'Verdun', 2, World::at('2027-03-20 08:00'))], $carpool->waiting);
        self::assertSame('America/Toronto', $carpool->waiting[0]->since->getTimezone()->getName());
    }

    public function testTheTeamReadsWhoWaitsAndTheRidesThatFit(): void
    {
        $far = $this->world->ride('a', World::offer('2027-04-10 05:00', area: 'Québec', coordinates: Coordinates::of(46.81, -71.21)));
        $near = $this->world->ride('b', World::offer('2027-04-10 05:20', area: 'Longueuil', coordinates: Coordinates::of(45.53, -73.51)));
        $this->world->ride('c', World::offer(seats: 1));
        $this->world->ride('back', direction: Direction::FromEvent);
        $this->world->ride('ada');

        $asked = $this->world->ride('d');
        $this->world->ask($asked, 'ada');
        $area = new Area('Montréal', Coordinates::of(45.5, -73.57));
        $waiting = $this->world->waiting->join(World::EVENT, Direction::ToEvent, 'ada', $area, 2);
        $this->world->names->forget();

        $team = $this->world->board->team($this->event, 'organiser');

        self::assertSame([1, 1, 1, 6], [$team->page, $team->pages, $team->total, \count($team->rides)]);
        $line = $team->waiting[0];
        self::assertSame([$waiting->id, Direction::ToEvent, 'Name of ada', 'Montréal', 2, '2027-03-20 08:00 America/Toronto', '/write/ada'], [$line->id, $line->direction, $line->member, $line->area, $line->seats, $line->since->format('Y-m-d H:i e'), $line->messages]);
        self::assertSame([[$near->id, 6], [$far->id, 233]], array_map(static fn (RideCard $card): array => [$card->id, $card->kilometersAway], $line->rides));
        self::assertSame('Name of b', $line->rides[0]->driver);
        self::assertCount(2, $this->world->names->asked, 'the names are read once for the people, once for the drivers');
        self::assertStringNotContainsString('library', print_r($team, true));
    }

    public function testThePagesOfTheTeamAndTheRidesProposed(): void
    {
        for ($i = 0; $i < 21; ++$i) {
            $this->world->ride('driver-'.$i);
        }

        for ($i = 0; $i < 51; ++$i) {
            $this->world->waiting->join(World::EVENT, Direction::ToEvent, 'member-'.$i, new Area('Verdun'));
        }

        $page = fn (int $number): array => (static fn (TeamView $team): array => [$team->page, $team->pages, $team->total, \count($team->waiting), $team->waiting[0]->member])($this->world->board->team($this->event, 'organiser', $number));
        $all = array_map(static fn (WaitingPassenger $one): string => 'Name of '.$one->member, $this->world->repository->waiting(World::EVENT));

        self::assertSame([1, 3, 51, 25, $all[0]], $page(0));
        self::assertSame([2, 3, 51, 25, $all[25]], $page(2));
        self::assertSame([3, 3, 51, 1, $all[50]], $page(9));
        self::assertCount(20, $this->world->board->team($this->event, 'organiser')->waiting[0]->rides);
        self::assertSame([1, 0, []], (static fn (TeamView $team): array => [$team->pages, $team->total, $team->waiting])($this->world->board->team($this->world->event('autumn'), 'organiser')));
    }

    public function testWithoutNamesNorBlocksNorMessages(): void
    {
        $board = new CarpoolBoard($this->world->repository, $this->world->clock);
        $ride = $this->world->ride();
        $view = $board->ride($this->event, $ride->id, 'ada');

        self::assertSame([null, null], [$view->card->driver, $view->messages]);
        $this->world->ride('other');
        self::assertCount(2, $board->search($this->event, 'ada', Direction::ToEvent)->rides);

        $this->world->ask($ride, 'bob');
        self::assertNull($board->ride($this->event, $ride->id, 'driver')->requests[0]->messages);
        $this->world->waiting->join(World::EVENT, Direction::ToEvent, 'eve', new Area('Verdun'));
        self::assertNull($board->team($this->event, 'organiser')->waiting[0]->messages);
    }

    public function testAnAreaIsFoundOnceAGeocoderIsThere(): void
    {
        self::assertNull(new AreaLocator()->area('Rosemont')->coordinates());
        $asked = [];
        $silent = $this->geocoder(static function (string $address, ?string $locale) use (&$asked): array {
            $asked = [$address, $locale];

            return [];
        });
        self::assertNull(new AreaLocator($silent)->area(' Rosemont ', 'fr')->coordinates());
        self::assertSame(['Rosemont', 'fr'], $asked);

        $broken = new AreaLocator($this->geocoder(static fn (): array => throw GeocodingFailed::because('test', 'it is down.')))->area('Rosemont');
        self::assertSame(['Rosemont', null], [$broken->label(), $broken->coordinates()]);

        $found = new AreaLocator($this->geocoder(static fn (): array => [new Place(Coordinates::of(45.54876, -73.59812), 'test'), new Place(Coordinates::of(1.0, 1.0), 'test')]))->area('Rosemont');
        self::assertEquals(Coordinates::of(45.55, -73.6), $found->coordinates());
    }

    /**
     * @param Closure(string, ?string): list<Place> $answer
     */
    private function geocoder(Closure $answer): Geocoder
    {
        return new readonly class($answer) implements Geocoder {
            /**
             * @param Closure(string, ?string): list<Place> $answer
             */
            public function __construct(private Closure $answer)
            {
            }

            #[Override]
            public function geocode(string $address, ?string $locale = null): array
            {
                return ($this->answer)($address, $locale);
            }

            #[Override]
            public function reverse(Coordinates $at, ?string $locale = null): array
            {
                return [];
            }
        };
    }

    public function testByDefaultTheSearchReadsTheFirstPageForOneSeat(): void
    {
        $rides = [];

        for ($i = 0; $i < 21; ++$i) {
            $rides[] = $this->world->ride('driver-'.$i, World::offer(seats: 1))->id;
        }

        $page = $this->world->board->search($this->event, 'ada', Direction::ToEvent);

        self::assertSame([1, 2, 21], [$page->page, $page->pages, $page->total]);
        self::assertSame(\array_slice($rides, 0, 20), $this->ids($page));
    }

    public function testByDefaultTheTeamReadsTheFirstPage(): void
    {
        for ($i = 0; $i < 26; ++$i) {
            $this->world->waiting->join(World::EVENT, Direction::ToEvent, 'member-'.$i, new Area('Verdun'));
        }

        self::assertSame(1, $this->world->board->team($this->event, 'organiser')->page);
    }

    public function testARideWithoutEnoughSeatsLeftIsNotSuggested(): void
    {
        $full = $this->world->ride('a');
        $this->world->accepted($full, 'bob', 2);
        $exact = $this->world->ride('b');
        $this->world->accepted($exact, 'eve');
        $this->world->waiting->join(World::EVENT, Direction::ToEvent, 'ada', new Area('Verdun'), 2);

        self::assertSame([$exact->id], array_map(static fn (RideCard $card): string => $card->id, $this->world->board->team($this->event, 'organiser')->waiting[0]->rides));
    }

    public function testTheListsAreListsWhateverIsLeftOut(): void
    {
        $this->world->ride('early', World::offer('2027-04-10 05:00'));
        $ride = $this->world->ride('driver');
        $this->world->ride('driver', World::offer('2027-04-10 07:30'));
        $this->world->ride('zoe', World::offer('2027-04-10 08:00'));
        $this->world->waiting->join(World::EVENT, Direction::ToEvent, 'ada', new Area('Verdun'));
        $this->world->waiting->propose(World::EVENT, $this->world->repository->waiting(World::EVENT)[0]->id, $ride->id);
        $this->world->ask($ride, 'bob');
        $this->world->travel('2027-04-10 06:00');
        $this->world->names->forget();

        $team = $this->world->board->team($this->event, 'organiser');
        self::assertSame([0, 1, 2], array_keys($team->rides));
        self::assertSame([['ada'], ['driver', 'zoe']], $this->world->names->asked);

        self::assertSame([0], array_keys($this->view($ride, 'driver')->requests));

        $this->world->board->search($this->event, 'zoe', Direction::ToEvent);
        $asked = $this->world->meetings->asked;
        self::assertSame(['driver'], array_last($asked));

        $this->world->board->search($this->event, 'ada', Direction::ToEvent);
        $asked = $this->world->meetings->asked;
        self::assertSame(['driver', 'zoe'], array_last($asked));
    }

    public function testANameFoundCountsAsThereAndNoNearer(): void
    {
        $here = Coordinates::of(45.55, -73.6);
        $same = $this->world->ride('a', World::offer('2027-04-10 05:00', area: 'Petite-Patrie', coordinates: $here));
        $next = $this->world->ride('b', World::offer('2027-04-10 05:10', area: 'Villeray', coordinates: Coordinates::of(45.56, -73.6)));
        $named = $this->world->ride('c', World::offer('2027-04-10 05:20'));

        self::assertSame([$same->id, $named->id, $next->id], $this->ids($this->world->board->search($this->event, 'ada', Direction::ToEvent, near: new Area('Rosemont', $here))));
    }
}
