<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Application;

use Override;
use Phil\SpeakersBundle\Application\AvailabilityPlanner;
use Phil\SpeakersBundle\Application\View\CommonAvailability;
use Phil\SpeakersBundle\Application\View\ScheduleConflict;
use Phil\SpeakersBundle\Tests\Unit\Fixture\Refused;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AvailabilityPlanner::class)]
#[CoversClass(CommonAvailability::class)]
#[CoversClass(ScheduleConflict::class)]
final class AvailabilityPlannerTest extends TestCase
{
    use Refused;

    private World $world;

    private string $ana;

    private string $ben;

    #[Override]
    protected function setUp(): void
    {
        $this->world = World::inMemory();
        $this->world->event();

        $this->ana = $this->world->speaker('Ana', 'spring')->id;
        $this->ben = $this->world->speaker('Ben', 'spring')->id;
    }

    public function testWhatTheSpeakersHaveInCommon(): void
    {
        $talk = $this->world->talk($this->ana, $this->ben)->id;
        $common = $this->world->planner->common($talk);
        self::assertSame([['10 09:00-11 18:00'], [$this->ana, $this->ben]], [World::shown($common->windows), $common->unanswered]);

        $this->world->events->giveAvailability('spring', $this->ana, World::windows('2027-04-10 09:00', '2027-04-10 12:00', '2027-04-11 09:00', '2027-04-11 09:49'));
        self::assertSame([$this->ben], $this->world->planner->common($talk)->unanswered);
        $this->world->events->giveAvailability('spring', $this->ben, World::windows('2027-04-10 11:10', '2027-04-10 14:00', '2027-04-11 08:00', '2027-04-11 18:00'));

        $common = $this->world->planner->common(strtoupper($talk), 50);
        self::assertSame([['10 11:10-12:00'], []], [World::shown($common->windows), $common->unanswered]);
        self::assertSame([], World::shown($this->world->planner->common($talk, 51)->windows));

        foreach ([1, 0, -5] as $minutes) {
            self::assertSame(['10 11:10-12:00', '11 09:00-09:49'], World::shown($this->world->planner->common($talk, $minutes)->windows));
        }

        $this->world->events->giveAvailability('spring', $this->ben, World::windows());
        self::assertEquals(new CommonAvailability(World::windows(), []), $this->world->planner->common($talk));
    }

    /**
     * Their other talks are taken out, at any event; the talk itself is not, since it is what moves.
     */
    public function testTheirOtherTalksAreTakenOut(): void
    {
        $this->world->event('autumn');
        $this->world->events->invite('autumn', $this->ana);

        $talk = $this->world->talk($this->ana, $this->ben)->id;
        $elsewhere = $this->world->talks->create('autumn', 'Maps', null, [$this->ana]);
        $this->world->talks->schedule($elsewhere->id, World::span('2027-04-10 13:00', '2027-04-10 14:00'));
        $this->world->talks->create('spring', 'Without a time', null, [$this->ben]);

        $second = $this->world->talks->create('spring', 'Another', null, [$this->ben]);
        $this->world->talks->schedule($second->id, World::span('2027-04-11 09:00', '2027-04-11 18:00'));
        $this->world->events->giveAvailability('spring', $this->ana, World::windows('2027-04-10 09:00', '2027-04-11 18:00'));

        self::assertSame(['10 09:00-13:00', '10 14:00-11 09:00'], World::shown($this->world->planner->common($talk)->windows));
        self::assertSame(['10 09:00-10:00', '10 11:00-11 09:00'], World::shown($this->world->planner->common($this->world->talks->create('spring', 'New', null, [$this->ben])->id)->windows));
    }

    public function testATalkWithoutASpeakerHasTheWholeEvent(): void
    {
        self::assertSame(['10 09:00-11 18:00'], World::shown($this->world->planner->common($this->world->talk()->id)->windows));
        self::assertNotFound('talk', fn (): CommonAvailability => $this->world->planner->common('unknown'));
        $talk = $this->world->talk()->id;
        $this->world->connection->executeStatement('DELETE FROM phil_speakers_event');
        self::assertNotFound('event', fn (): CommonAvailability => $this->world->planner->common($talk));
        self::assertNotFound('event', fn (): array => $this->world->planner->conflicts('spring'));
    }

    /**
     * A span of less than a minute holds no talk; one of a minute may.
     */
    public function testTheShortestSpans(): void
    {
        $talk = $this->world->talks->create('spring', 'Maps', null, [$this->ana])->id;
        $this->world->events->giveAvailability('spring', $this->ana, World::windows('2027-04-10 09:00:00', '2027-04-10 09:00:59', '2027-04-10 10:00', '2027-04-10 10:01', '2027-04-10 11:00', '2027-04-10 11:02'));
        $all = ['10 10:00-10:01', '10 11:00-11:02'];

        self::assertSame([$all, $all, $all, ['10 11:00-11:02']], [World::shown($this->world->planner->common($talk)->windows), ...array_map(fn (int $minutes): array => World::shown($this->world->planner->common($talk, $minutes)->windows), [0, 1, 2])]);
    }

    /**
     * A participation whose row went by another way has given no answer.
     */
    public function testASpeakerWhoIsNoLongerInvited(): void
    {
        $talk = $this->world->talk($this->ana)->id;
        $this->world->connection->executeStatement('DELETE FROM phil_speakers_participation');
        self::assertSame([$this->ana], $this->world->planner->common($talk)->unanswered);
    }

    public function testTheConflictsOfAnEvent(): void
    {
        $this->world->talks->create('spring', 'Without a time', null, [$this->ana]);
        $this->scheduled('10:00', '11:00', $this->ana);
        $second = $this->scheduled('11:00', '12:00', $this->ana, $this->ben);
        $third = $this->scheduled('11:59', '13:00', $this->ana);
        $fourth = $this->scheduled('12:30', '14:00', $this->ana);

        $overlaps = [new ScheduleConflict($third, $this->ana, $second), new ScheduleConflict($fourth, $this->ana, $third)];
        self::assertEquals($overlaps, $this->world->planner->conflicts('spring'));

        $this->world->events->giveAvailability('spring', $this->ana, World::windows('2027-04-10 10:00', '2027-04-10 13:00'));
        $this->world->events->giveAvailability('spring', $this->ben, World::windows());
        self::assertEquals([new ScheduleConflict($second, $this->ben), $overlaps[0], new ScheduleConflict($fourth, $this->ana), $overlaps[1]], $this->world->planner->conflicts('spring'));
    }

    /**
     * A talk of these speakers on the first day.
     */
    private function scheduled(string $from, string $until, string ...$speakers): string
    {
        $talk = $this->world->talks->create('spring', 'At '.$from, null, array_values($speakers))->id;
        $this->world->talks->schedule($talk, World::span('2027-04-10 '.$from, '2027-04-10 '.$until));

        return $talk;
    }
}
