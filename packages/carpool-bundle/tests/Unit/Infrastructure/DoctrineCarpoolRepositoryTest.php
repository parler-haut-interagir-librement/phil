<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Domain\Model\CarpoolEvent;
use Phil\CarpoolBundle\Domain\Model\Ride;
use Phil\CarpoolBundle\Infrastructure\Doctrine\DoctrineCarpoolRepository;
use Phil\CarpoolBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * What the entity manager still holds in memory: nothing of a change that failed, nothing older than the tables.
 */
#[CoversClass(DoctrineCarpoolRepository::class)]
final class DoctrineCarpoolRepositoryTest extends TestCase
{
    private World $world;

    #[Override]
    protected function setUp(): void
    {
        $this->world = new World();
        $this->world->event();
    }

    private function newEvent(string $id): CarpoolEvent
    {
        return new CarpoolEvent($id, 'Autumn Days', 'Québec', 'America/Toronto', World::at('2027-10-10 09:00'), World::at('2027-10-11 18:00'));
    }

    public function testAChangeThatFailedIsNeverWrittenLater(): void
    {
        $ride = $this->world->ride();
        $request = $this->world->ask($ride, 'ada');
        $waiting = $this->world->waiting->join(World::EVENT, Direction::ToEvent, 'bob', new Area('Verdun'));
        $added = new Ride('01963a1e-0000-7000-8000-000000000001', World::EVENT, Direction::ToEvent, 'eve', World::offer(), $this->world->clock->now());

        try {
            $this->world->repository->lock(World::EVENT, function (CarpoolEvent $event) use ($ride, $request, $waiting, $added): never {
                $event->revise('Changed', 'Elsewhere', 'America/Toronto', $event->startsAt(), $event->endsAt());
                $ride->change(World::offer(seats: 5), 0);
                $request->decline();
                $waiting->change(new Area('Changed'), 3);
                $this->world->repository->add($added);

                throw new RuntimeException('The change fails.');
            });
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The change fails.', $runtimeException->getMessage());
        }

        $this->world->repository->addEvent($this->newEvent('autumn'));
        $connection = $this->world->entityManager->getConnection();

        self::assertSame([2, 1, 1, 1], $this->world->rows());
        self::assertSame('Spring Days', $connection->fetchOne("SELECT name FROM phil_carpool_event WHERE id = 'spring'"));
        self::assertSame([3, 'pending', 'Verdun'], [$connection->fetchOne('SELECT seats FROM phil_carpool_ride'), $connection->fetchOne('SELECT status FROM phil_carpool_request'), $connection->fetchOne('SELECT area_label FROM phil_carpool_waiting')]);
    }

    public function testAnEventRemovedLeavesNothingOfItInMemory(): void
    {
        $ride = $this->world->ride();
        $this->world->repository->lock(World::EVENT, function (CarpoolEvent $event): void {
            $this->world->entityManager->persist($this->newEvent('autumn'));
            $this->world->repository->add(new Ride('01963a1e-0000-7000-8000-000000000001', World::EVENT, Direction::ToEvent, 'eve', World::offer(), $this->world->clock->now()));
            $this->world->repository->removeEvent($event);
        });

        self::assertFalse($this->world->entityManager->contains($ride));
        self::assertSame([1, 0, 0, 0], $this->world->rows());
        self::assertInstanceOf(CarpoolEvent::class, $this->world->repository->event('autumn'), 'what else was to be written still is');
    }

    public function testWhatIsReadIsWhatTheTablesHold(): void
    {
        $ride = $this->world->ride();
        $this->world->entityManager->getConnection()->executeStatement('UPDATE phil_carpool_ride SET seats = 5');
        self::assertSame(5, $this->world->repository->ride($ride->id)?->seats());

        $this->world->entityManager->getConnection()->executeStatement('UPDATE phil_carpool_ride SET seats = 6');
        self::assertSame(6, $this->world->repository->rides(World::EVENT)[0]->seats());

        $this->world->entityManager->getConnection()->executeStatement("UPDATE phil_carpool_event SET name = 'Renamed'");
        self::assertSame('Renamed', $this->world->repository->event(World::EVENT)?->name());
    }

    public function testAnIdentifierIsFoundInCapitals(): void
    {
        $ride = $this->world->ride();

        self::assertSame($ride, $this->world->repository->ride(strtoupper($ride->id)));
        self::assertNull($this->world->repository->ride('none'));
    }
}
