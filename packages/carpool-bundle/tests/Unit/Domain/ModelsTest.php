<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Domain;

use DateTimeZone;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Enum\Refusal;
use Phil\CarpoolBundle\Domain\Enum\RequestStatus;
use Phil\CarpoolBundle\Domain\Enum\RideFeature;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Domain\Model\CarpoolEvent;
use Phil\CarpoolBundle\Domain\Model\Ride;
use Phil\CarpoolBundle\Domain\Model\SeatRequest;
use Phil\CarpoolBundle\Domain\Model\WaitingPassenger;
use Phil\CarpoolBundle\Domain\ValueObject\RideOffer;
use Phil\CarpoolBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\CarpoolBundle\Tests\Unit\Fixture\World;
use Phil\Geo\Coordinates;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\CarpoolBundle\Domain')]
final class ModelsTest extends TestCase
{
    use AssertsRefusal;

    private const string ID = '01963a1e-0000-7000-8000-000000000001';

    private const string OTHER = '01963a1e-0000-7000-8000-000000000002';

    private function ride(?RideOffer $offer = null, string $id = self::ID): Ride
    {
        return new Ride($id, 'spring', Direction::ToEvent, 'driver', $offer ?? World::offer(), World::at('2027-03-20 08:00:00.5'));
    }

    public function testAnAreaKeepsNoMoreThanTwoDecimals(): void
    {
        $area = new Area(' Rosemont ', Coordinates::of(45.54876, -73.59812));

        self::assertSame('Rosemont', $area->label());
        self::assertEquals(Coordinates::of(45.55, -73.6), $area->coordinates());
        self::assertEquals(Coordinates::of(90.0, -180.0), new Area('Pole', Coordinates::of(89.999, -179.999))->coordinates());
        self::assertNull(new Area('Rosemont')->coordinates());
        self::assertSame(str_repeat('é', 120), new Area(str_repeat('é', 120))->label());
        self::assertRefused(Refusal::Line, static fn (): Area => new Area(str_repeat('é', 121)), ['%max%' => 120]);
    }

    public function testTheDistanceBetweenTwoAreas(): void
    {
        $montreal = new Area('Montréal', Coordinates::of(45.5, -73.57));
        $quebec = new Area('Québec', Coordinates::of(46.81, -71.21));

        self::assertSame(233, $montreal->kilometersTo($quebec));
        self::assertSame(1, $montreal->kilometersTo(new Area('Near', Coordinates::of(45.51, -73.57))));
        self::assertSame(0, new Area('One', Coordinates::of(10.0, 180.0))->kilometersTo(new Area('Other', Coordinates::of(10.0, -180.0))));
        self::assertNull($montreal->kilometersTo(new Area('Québec')));
        self::assertNull(new Area('Québec')->kilometersTo($montreal));
    }

    public function testAnEventEndsAfterItStartsWithinAYear(): void
    {
        $event = static fn (string $end, string $name = 'Spring', string $place = 'Here', string $zone = 'America/Toronto'): CarpoolEvent => new CarpoolEvent('spring', $name, $place, $zone, World::at('2027-04-10 09:00'), World::at($end));

        self::assertSame('2027-04-10 09:00:01 America/Toronto', $event('2027-04-10 09:00:01')->endsAt()->format('Y-m-d H:i:s e'));
        self::assertSame('2027-04-10 09:00:00 America/Toronto', $event('2028-04-10 09:00:00')->startsAt()->format('Y-m-d H:i:s e'));
        self::assertRefused(Refusal::Period, static fn (): CarpoolEvent => $event('2027-04-10 09:00'));
        self::assertRefused(Refusal::Period, static fn (): CarpoolEvent => $event('2028-04-10 09:00:01'));
        self::assertRefused(Refusal::Line, static fn (): CarpoolEvent => $event('2027-04-11', name: str_repeat('a', 201)), ['%max%' => 200]);
        self::assertRefused(Refusal::Line, static fn (): CarpoolEvent => $event('2027-04-11', place: str_repeat('a', 201)), ['%max%' => 200]);
        self::assertSame([200, 200], [mb_strlen($event('2027-04-11', name: str_repeat('é', 200))->name()), mb_strlen($event('2027-04-11', place: str_repeat('é', 200))->place())]);
        self::assertRefused(Refusal::Timezone, static fn (): CarpoolEvent => $event('2027-04-11', zone: 'Nowhere'));
        self::assertRefused(Refusal::Identifier, static fn (): CarpoolEvent => new CarpoolEvent('a b', 'Spring', 'Here', 'UTC', World::at('2027-04-10'), World::at('2027-04-11')));
    }

    public function testTheDeparturesFollowTheClockOfTheEvent(): void
    {
        // The clocks go forward on 14 March 2027: a week before is seven calendar days, not 168 hours.
        $event = new CarpoolEvent('march', 'March', 'Here', 'America/Toronto', World::at('2027-03-15 09:00'), World::at('2027-03-16 18:00'));
        $format = static fn (Direction $direction): array => array_map(static fn (object $moment): string => $moment->format('Y-m-d H:i P'), $event->departures($direction));

        self::assertSame(['2027-03-08 09:00 -05:00', '2027-03-16 18:00 -04:00'], $format(Direction::ToEvent));
        self::assertSame(['2027-03-15 09:00 -04:00', '2027-03-23 18:00 -04:00'], $format(Direction::FromEvent));
    }

    public function testTheBoundsOfAnOffer(): void
    {
        self::assertSame([1, 50], [World::offer(seats: 1)->seats, World::offer(seats: 50)->seats]);
        self::assertSame([1, 10000], [World::offer(kilometers: 1)->kilometers, World::offer(kilometers: 10000)->kilometers]);
        self::assertSame(500, mb_strlen(World::offer(meetingPoint: str_repeat('é', 500))->meetingPoint));

        foreach ([0, 51] as $seats) {
            self::assertRefused(Refusal::Seats, static fn (): RideOffer => World::offer(seats: $seats), ['%max%' => 50]);
        }

        foreach ([0, 10001] as $kilometers) {
            self::assertRefused(Refusal::Distance, static fn (): RideOffer => World::offer(kilometers: $kilometers), ['%max%' => 10000]);
        }

        self::assertRefused(Refusal::Amount, static fn (): RideOffer => World::offer(contribution: '-0.01'));
        self::assertRefused(Refusal::Text, static fn (): RideOffer => World::offer(meetingPoint: str_repeat('é', 501)), ['%max%' => 500]);
    }

    public function testTheFeaturesAreKeptOnceInTheOrderOfTheList(): void
    {
        $offer = new RideOffer(World::at('2027-04-10 06:30'), new Area('Rosemont'), 'Here', 3, 140, World::dollars('0'), [RideFeature::SmokeFree, RideFeature::ChildSeat, RideFeature::SmokeFree]);

        self::assertSame([RideFeature::ChildSeat, RideFeature::SmokeFree], $offer->features);
        self::assertSame([RideFeature::ChildSeat, RideFeature::SmokeFree], $this->ride($offer)->features());
    }

    public function testARideReadsBackWhatWasOffered(): void
    {
        $ride = $this->ride();

        self::assertSame([self::ID, 'spring', Direction::ToEvent, 'driver'], [$ride->id, $ride->event, $ride->direction, $ride->driver]);
        self::assertSame('2027-04-10 10:30 UTC', $ride->departsAt(new DateTimeZone('UTC'))->format('Y-m-d H:i e'));
        self::assertSame(['Rosemont', 'In front of the library', 3, 140, '10.00', 'CAD'], [$ride->area()->label(), $ride->meetingPoint(), $ride->seats(), $ride->kilometers(), $ride->contribution()->toDecimal(), $ride->contribution()->currency->code]);
        self::assertSame('2027-03-20 12:00:00.000000 UTC', $ride->offeredAt()->format('Y-m-d H:i:s.u e'));
        self::assertTrue($ride->isDrivenBy('driver'));
        self::assertFalse($ride->isDrivenBy('Driver'));
        self::assertFalse($ride->hasLeftAt(World::at('2027-04-10 06:29:59')));
        self::assertTrue($ride->hasLeftAt(World::at('2027-04-10 06:30:00')));
        self::assertRefused(Refusal::Identifier, fn (): Ride => $this->ride(id: 'one'));
    }

    public function testARideChangedKeepsWhatItsPassengersAgreedTo(): void
    {
        $ride = $this->ride();

        $ride->change(World::offer('2027-04-10 07:00', seats: 2, contribution: '10.00'), 2);
        self::assertSame(2, $ride->seats());

        self::assertRefused(Refusal::SeatsTaken, static fn () => $ride->change(World::offer(seats: 1), 2), ['%taken%' => 2]);
        self::assertRefused(Refusal::ContributionRaised, static fn () => $ride->change(World::offer(contribution: '10.01'), 1));
        self::assertRefused(Refusal::ContributionRaised, static fn () => $ride->change(new RideOffer(World::at('2027-04-10 07:00'), new Area('Here'), 'Here', 3, 140, Money::ofDecimal('5.00', Currency::of('EUR'))), 1));
        self::assertSame('2027-04-10 07:00', $ride->departsAt(new DateTimeZone('America/Toronto'))->format('Y-m-d H:i'));

        $ride->change(World::offer(contribution: '12.00'), 0);
        self::assertSame('12.00', $ride->contribution()->toDecimal());
    }

    public function testTwoRidesPointToEachOther(): void
    {
        $there = $this->ride();
        $back = $this->ride(id: self::OTHER);
        self::assertNull($there->other());

        $there->pairWith($back);
        self::assertSame([self::OTHER, self::ID], [$there->other(), $back->other()]);

        $back->unpair();
        self::assertNull($back->other());
    }

    public function testTwoRidesNeverShareTheirArea(): void
    {
        $offer = World::offer();

        self::assertNotSame($this->ride($offer)->area(), $this->ride($offer)->area());
    }

    public function testTheLifeOfARequest(): void
    {
        $request = new SeatRequest(self::OTHER, $this->ride(), 'passenger', 2, World::at('2027-03-20 08:00:00.5'), proposed: true);
        self::assertSame([self::OTHER, 'spring', self::ID, 'passenger', 2, RequestStatus::Proposed], [$request->id, $request->event, $request->ride, $request->passenger, $request->seats(), $request->status()]);
        self::assertSame('2027-03-20 12:00:00.000000 UTC', $request->askedAt()->format('Y-m-d H:i:s.u e'));
        self::assertTrue($request->isAskedBy('passenger'));
        self::assertFalse($request->isAskedBy('Passenger'));
        self::assertRefused(Refusal::NotPending, $request->accept(...));
        self::assertRefused(Refusal::NotPending, $request->decline(...));
        self::assertRefused(Refusal::NotDeclined, $request->reconsider(...));

        $request->confirm(1, World::at('2027-03-21 08:00:00.5'));
        self::assertSame([1, RequestStatus::Pending, '2027-03-21 12:00:00.000000 UTC'], [$request->seats(), $request->status(), $request->askedAt()->format('Y-m-d H:i:s.u e')]);
        self::assertRefused(Refusal::NotPending, static fn () => $request->confirm(1, World::at('2027-03-21')));

        $request->accept();
        self::assertTrue($request->is(RequestStatus::Accepted));
        $request->decline();
        self::assertTrue($request->is(RequestStatus::Declined));
        $request->reconsider();
        self::assertTrue($request->is(RequestStatus::Pending));
        self::assertFalse($request->is(RequestStatus::Declined));
        $request->decline();
        self::assertSame(RequestStatus::Declined, $request->status());
    }

    public function testTheBoundsOfTheSeatsAskedFor(): void
    {
        $ask = fn (int $seats): int => new SeatRequest(self::OTHER, $this->ride(), 'passenger', $seats, World::at('2027-03-20'))->seats();
        $wait = static fn (int $seats): int => new WaitingPassenger(self::OTHER, 'spring', Direction::ToEvent, 'passenger', new Area('Rosemont'), $seats, World::at('2027-03-20'))->seats();

        foreach ([$ask, $wait] as $seats) {
            self::assertSame([1, 50], [$seats(1), $seats(50)]);

            foreach ([0, 51] as $refused) {
                self::assertRefused(Refusal::Seats, static fn (): int => $seats($refused), ['%max%' => 50]);
            }
        }
    }

    public function testSomeoneWaiting(): void
    {
        $waiting = new WaitingPassenger(self::ID, 'spring', Direction::FromEvent, 'passenger', new Area('Rosemont'), 2, World::at('2027-03-20 08:00:00.5'));

        self::assertSame([self::ID, 'spring', Direction::FromEvent, 'passenger', 'Rosemont', 2, '2027-03-20 12:00:00.000000 UTC'], [$waiting->id, $waiting->event, $waiting->direction, $waiting->member, $waiting->area()->label(), $waiting->seats(), $waiting->since()->format('Y-m-d H:i:s.u e')]);

        $waiting->change(new Area('Verdun'), 3);
        self::assertSame(['Verdun', 3], [$waiting->area()->label(), $waiting->seats()]);
    }

    public function testTheTranslationKeys(): void
    {
        self::assertSame(['direction.to_event', 'status.proposed', 'feature.child_seat', 'refusal.not_declined'], [Direction::ToEvent->translationKey(), RequestStatus::Proposed->translationKey(), RideFeature::ChildSeat->translationKey(), Refusal::NotDeclined->translationKey()]);
    }

    public function testEveryCaseHasItsSentence(): void
    {
        foreach (['en', 'fr'] as $locale) {
            /** @var array<string, string> $catalog */
            $catalog = require \dirname(__DIR__, 3).'/translations/phil_carpool.'.$locale.'.php';

            foreach ([...Direction::cases(), ...RequestStatus::cases(), ...RideFeature::cases(), ...Refusal::cases()] as $case) {
                self::assertArrayHasKey($case->translationKey(), $catalog);
            }
        }
    }

    public function testAFeatureNoLongerInTheListIsLeftOut(): void
    {
        $world = new World();
        $world->event();

        $ride = $world->ride();
        $world->entityManager->getConnection()->executeStatement('UPDATE phil_carpool_ride SET features = \'["gone","pets"]\'');

        self::assertSame([RideFeature::Pets], $world->repository->ride($ride->id)?->features());
    }

    public function testTheColumnOfTheDirectionHoldsEveryCase(): void
    {
        foreach ([Ride::class, WaitingPassenger::class] as $class) {
            self::assertSame(16, new World()->entityManager->getClassMetadata($class)->getFieldMapping('direction')->length);
        }
    }
}
