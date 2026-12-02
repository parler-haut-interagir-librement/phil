<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use DateTimeZone;
use Phil\GroupsBundle\Application\GroupPages;
use Phil\GroupsBundle\Application\Meetings;
use Phil\GroupsBundle\Domain\Enum\JoinPolicy;
use Phil\GroupsBundle\Domain\Enum\Visibility;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Domain\ValueObject\Occurrence;
use Phil\GroupsBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The size of the pages and listings a call returns when it is given no limit, and the order of the upcoming occurrences.
 */
#[CoversClass(GroupPages::class)]
#[CoversClass(Meetings::class)]
final class DefaultLimitsTest extends TestCase
{
    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('America/Toronto'));
    }

    private function group(World $world, JoinPolicy $joinPolicy = JoinPolicy::Open): Group
    {
        return $world->groups->create('ana', 'chess', 'Chess', '', Visibility::Public, $joinPolicy);
    }

    public function testTheDirectoryListsFiftyGroups(): void
    {
        $world = new World();

        for ($i = 0; $i < 51; ++$i) {
            $world->groups->create('ana', \sprintf('club-%02d', $i), 'Club');
        }

        self::assertCount(50, $world->pages->directory());
    }

    public function testTheMembersAreFifty(): void
    {
        $world = new World();
        $group = $this->group($world);

        for ($i = 0; $i < 50; ++$i) {
            $world->groups->join($group->id(), 'member-'.$i);
        }

        self::assertCount(50, $world->pages->members($group->id(), 'ana'));
    }

    public function testTheRequestsAreFifty(): void
    {
        $world = new World();
        $group = $this->group($world, JoinPolicy::Request);

        for ($i = 0; $i < 51; ++$i) {
            $world->groups->join($group->id(), 'member-'.$i);
        }

        self::assertCount(50, $world->pages->requests($group->id(), 'ana'));
    }

    public function testTheOccurrencesOfAMeetingAreAHundred(): void
    {
        $world = new World();
        $group = $this->group($world);
        $meeting = $world->meetings->schedule($group->id(), 'ana', 'Daily', $this->at('2026-12-03 19:00'), 'FREQ=DAILY');

        self::assertCount(100, $world->meetings->occurrences($meeting->id(), 'ana', $this->at('2026-12-01'), $this->at('2028-12-01')));
    }

    public function testTheUpcomingOccurrencesAreTwenty(): void
    {
        $world = new World();
        $group = $this->group($world);
        $world->meetings->schedule($group->id(), 'ana', 'Daily', $this->at('2026-12-03 19:00'), 'FREQ=DAILY');

        self::assertCount(20, $world->meetings->upcoming($group->id(), 'ana', $this->at('2026-12-01'), $this->at('2028-12-01')));
    }

    public function testTheUpcomingOccurrencesFollowTheirStartThenTheirMeeting(): void
    {
        $world = new World();
        $group = $this->group($world);
        $later = $world->meetings->schedule($group->id(), 'ana', 'Later', $this->at('2026-12-10 19:00'));
        $first = $world->meetings->schedule($group->id(), 'ana', 'First', $this->at('2026-12-09 19:00'));
        $second = $world->meetings->schedule($group->id(), 'ana', 'Second', $this->at('2026-12-09 19:00'));
        $third = $world->meetings->schedule($group->id(), 'ana', 'Third', $this->at('2026-12-09 19:00'));

        $tied = [$first->id(), $second->id(), $third->id()];
        sort($tied);

        $upcoming = $world->meetings->upcoming($group->id(), 'ana', $this->at('2026-12-01'), $this->at('2026-12-31'));

        self::assertSame([...$tied, $later->id()], array_map(static fn (Occurrence $occurrence): string => $occurrence->meetingId, $upcoming));
    }

    public function testTheAttendanceIsAHundred(): void
    {
        $world = new World();
        $group = $this->group($world);
        $meeting = $world->meetings->schedule($group->id(), 'ana', 'Once', $this->at('2026-12-01 19:00'));

        for ($i = 0; $i < 101; ++$i) {
            $world->groups->join($group->id(), 'member-'.$i);
            $world->meetings->record($meeting->id(), 'ana', $this->at('2026-12-01 19:00'), 'member-'.$i, true);
        }

        self::assertCount(100, $world->meetings->attendance($meeting->id(), 'ana', $this->at('2026-12-01 19:00')));
    }
}
