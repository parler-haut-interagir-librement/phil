<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Enum\RideFeature;
use Phil\CarpoolBundle\Domain\Event\RideCancelled;
use Phil\CarpoolBundle\Domain\Event\SeatWithdrawn;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Domain\ValueObject\RideOffer;
use Phil\CarpoolBundle\Infrastructure\Privacy\CarpoolPrivacy;
use Phil\CarpoolBundle\Tests\Unit\Fixture\World;
use Phil\Geo\Coordinates;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CarpoolPrivacy::class)]
final class PrivacyTest extends TestCase
{
    private World $world;

    private CarpoolPrivacy $privacy;

    #[Override]
    protected function setUp(): void
    {
        $this->world = new World();
        $this->world->event();

        $this->privacy = new CarpoolPrivacy($this->world->repository, $this->world->rides, $this->world->seats, $this->world->waiting);
    }

    public function testTheExportHoldsWhatTheMemberGave(): void
    {
        $this->world->event('autumn');
        $ride = $this->world->ride('ada', new RideOffer(World::at('2027-04-10 06:30'), new Area('Rosemont', Coordinates::of(45.55, -73.6)), 'My own street', 3, 140, World::dollars('10'), [RideFeature::Pets]));
        $this->world->ask($ride, 'secret-passenger');
        $other = $this->world->ride('driver', World::offer(meetingPoint: 'The street of someone else'), event: 'autumn');
        $this->world->accepted($other, 'ada', 2);
        $this->world->waiting->join(World::EVENT, Direction::FromEvent, 'ada', new Area('Verdun'), 2);

        $export = $this->privacy->export(DataSubject::fromString('ada'));

        self::assertSame('carpool', $this->privacy->module()->value);
        self::assertSame([
            'rides' => [[
                'event' => 'spring',
                'direction' => 'to_event',
                'departs_at' => '2027-04-10T10:30:00+00:00',
                'area' => 'Rosemont',
                'coordinates' => Coordinates::of(45.55, -73.6)->toString(),
                'meeting_point' => 'My own street',
                'seats' => 3,
                'kilometers' => 140,
                'contribution' => '10.00 CAD',
                'features' => ['pets'],
                'offered_at' => '2027-03-20T12:00:00+00:00',
            ]],
            'seats' => [['event' => 'autumn', 'ride' => $other->id, 'seats' => 2, 'status' => 'accepted', 'asked_at' => '2027-03-20T12:00:00+00:00']],
            'waiting' => [['event' => 'spring', 'direction' => 'from_event', 'area' => 'Verdun', 'coordinates' => null, 'seats' => 2, 'since' => '2027-03-20T12:00:00+00:00']],
        ], $export);
        self::assertStringNotContainsString('someone else', json_encode($export, \JSON_THROW_ON_ERROR));
        self::assertSame([], $this->privacy->export(DataSubject::fromString('Ada')));
    }

    public function testTheErasureTellsThoseWhoCountedOnThem(): void
    {
        $ride = $this->world->ride('ada');
        $this->world->accepted($ride, 'bob');
        $other = $this->world->ride();
        $request = $this->world->ask($other, 'ada');
        $declining = $this->world->ride('eve');
        $this->world->seats->decline($this->world->ask($declining, 'ada')->id, 'eve');
        $this->world->waiting->join(World::EVENT, Direction::FromEvent, 'ada', new Area('Verdun'));
        $this->world->dispatcher->flush();

        $report = $this->privacy->erase(DataSubject::fromString('ada'));

        self::assertEquals(ErasureReport::of('carpool', ['phil_carpool_ride' => ErasureEffect::Deleted, 'phil_carpool_request' => ErasureEffect::Deleted, 'phil_carpool_waiting' => ErasureEffect::Deleted]), $report);
        self::assertEquals([new SeatWithdrawn(World::EVENT, $other->id, $request->id, 'driver', false), new RideCancelled(World::EVENT, $ride->id, 'ada', ['bob'])], $this->world->dispatcher->flush());
        self::assertSame([1, 2, 0, 0], $this->world->rows());
        self::assertSame([], $this->privacy->export(DataSubject::fromString('ada')));
        self::assertEquals($report, $this->privacy->erase(DataSubject::fromString('ada')));
    }

    public function testAProposalGoesWithTheWaitAndWhatIsGoneIsNoFailure(): void
    {
        $ride = $this->world->ride();
        $waiting = $this->world->waiting->join(World::EVENT, Direction::ToEvent, 'ada', new Area('Verdun'));
        $this->world->waiting->propose(World::EVENT, $waiting->id, $ride->id);
        $this->world->ride('ada');
        $this->world->ride('ada');
        // The first ride cancelled takes the rest of the event away with it.
        $this->world->dispatcher->on(RideCancelled::class, fn (): bool => $this->world->events->remove(World::EVENT));

        $this->privacy->erase(DataSubject::fromString('ada'));

        self::assertSame([0, 0, 0, 0], $this->world->rows());
        self::assertCount(1, array_filter($this->world->dispatcher->events, static fn (object $event): bool => $event instanceof RideCancelled));
    }

    public function testARequestDeclinedDuringTheErasureIsDeletedToo(): void
    {
        $this->world->ask($this->world->ride(), 'ada');
        $late = $this->world->ask($this->world->ride('eve'), 'ada');
        $elsewhere = new World($this->world->entityManager->getConnection(), create: false);
        $this->world->dispatcher->on(SeatWithdrawn::class, static fn () => $elsewhere->seats->decline($late->id, 'eve'));

        $this->privacy->erase(DataSubject::fromString('ada'));

        self::assertSame([1, 2, 0, 0], $this->world->rows());
        self::assertSame([], $this->privacy->export(DataSubject::fromString('ada')));
    }

    public function testARideWithoutCoordinatesIsExported(): void
    {
        $this->world->ride('ada');
        $export = $this->privacy->export(DataSubject::fromString('ada'));

        self::assertStringContainsString('"coordinates":null', json_encode($export, \JSON_THROW_ON_ERROR));
    }
}
