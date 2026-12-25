<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Application;

use Override;
use Phil\CarpoolBundle\Application\CarpoolEvents;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Enum\Refusal;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Domain\Model\CarpoolEvent;
use Phil\CarpoolBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\CarpoolBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\CarpoolBundle\Application')]
#[CoversNamespace('Phil\CarpoolBundle\Domain')]
#[CoversNamespace('Phil\CarpoolBundle\Infrastructure\Doctrine')]
final class CarpoolEventsTest extends TestCase
{
    use AssertsRefusal;

    private World $world;

    #[Override]
    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testAnEventIsOpenedThenRevised(): void
    {
        $this->world->event();
        $ride = $this->world->ride();

        $revised = $this->world->events->save(World::EVENT, 'Later', 'Québec', 'Europe/Paris', World::at('2027-05-10 09:00'), World::at('2027-05-11 18:00'));
        $this->world->entityManager->clear();
        $event = $this->world->events->get(World::EVENT);

        self::assertSame('Later', $revised->name());
        self::assertSame(['Later', 'Québec', '2027-05-10 15:00 Europe/Paris', '2027-05-12 00:00 Europe/Paris'], [$event->name(), $event->place(), $event->startsAt()->format('Y-m-d H:i e'), $event->endsAt()->format('Y-m-d H:i e')]);
        self::assertSame('2027-04-10 06:30', $this->world->repository->ride($ride->id)?->departsAt(World::at('now')->getTimezone())->format('Y-m-d H:i'), 'the rides stay as they are');
        self::assertSame([1, 1, 0, 0], $this->world->rows());
    }

    public function testWhatIsRefusedChangesNothing(): void
    {
        $this->world->event();

        self::assertRefused(Refusal::Identifier, fn (): CarpoolEvent => $this->world->event('a b'));
        self::assertRefused(Refusal::Line, fn (): CarpoolEvent => $this->world->events->save(World::EVENT, '', 'Here', 'UTC', World::at('2027-05-10'), World::at('2027-05-11')), ['%max%' => 200]);
        self::assertRefused(Refusal::Timezone, fn (): CarpoolEvent => $this->world->events->save(World::EVENT, 'New', 'Here', 'Nowhere', World::at('2027-05-10'), World::at('2027-05-11')));
        self::assertSame('Spring Days', $this->world->events->get(World::EVENT)->name());
        self::assertNotFound('event', fn (): CarpoolEvent => $this->world->events->get('autumn'));
    }

    public function testAnEventIsRemovedWithEverythingItHolds(): void
    {
        $this->world->event();
        $this->world->event('autumn');
        $this->world->accepted($this->world->ride(), 'ada');
        $this->world->waiting->join(World::EVENT, Direction::FromEvent, 'ada', new Area('Verdun'));

        $kept = $this->world->ride(event: 'autumn');

        self::assertTrue($this->world->events->remove(World::EVENT));
        self::assertSame([1, 1, 0, 0], $this->world->rows());
        self::assertSame($kept->id, $this->world->repository->ride($kept->id)?->id);
        self::assertFalse($this->world->events->remove(World::EVENT));
    }

    public function testThePurgeWaitsToTheSecond(): void
    {
        $this->world->event();
        $this->world->accepted($this->world->ride(), 'ada');
        $this->world->travel('2027-04-25 17:59:59');
        self::assertSame([], $this->world->events->purgeEnded());
        self::assertSame([1, 1, 1, 0], $this->world->rows());

        $this->world->clock->sleep(1);
        self::assertSame([World::EVENT], $this->world->events->purgeEnded());
        self::assertSame([0, 0, 0, 0], $this->world->rows());
    }

    public function testThePurgeTakesMoreThanABatch(): void
    {
        $expected = [];

        for ($i = 0; $i < 201; ++$i) {
            $expected[] = $this->world->event(\sprintf('event-%03d', $i))->id;
        }

        $this->world->events->save('later', 'Later', 'Here', 'UTC', World::at('2027-06-10'), World::at('2027-06-11'));
        $this->world->travel('2027-05-10 00:00');
        $this->world->entityManager->clear();

        self::assertSame($expected, $this->world->events->purgeEnded());
        self::assertSame([1, 0, 0, 0], $this->world->rows());
    }

    public function testThePurgeWaitsForTheDaysConfigured(): void
    {
        $this->world->event();
        $this->world->travel('2027-04-18 18:00');

        self::assertSame([], $this->world->events->purgeEnded());
        self::assertSame([World::EVENT], new CarpoolEvents($this->world->repository, $this->world->clock, 7)->purgeEnded());
    }
}
