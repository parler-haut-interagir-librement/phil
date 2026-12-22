<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Benchmark;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\Revs;
use Phil\GroupsBundle\Application\GroupModules;
use Phil\GroupsBundle\Application\GroupPages;
use Phil\GroupsBundle\Application\Groups;
use Phil\GroupsBundle\Application\Meetings;
use Phil\GroupsBundle\Infrastructure\Memory\InMemoryGroupRepository;
use Phil\GroupsBundle\Infrastructure\Memory\InMemoryMeetingRepository;
use Phil\GroupsBundle\Infrastructure\Policy\OpenCreationPolicy;
use Phil\Spaces\InMemorySpaceStore;
use Phil\Spaces\ModuleRegistry;
use Phil\Spaces\Spaces;
use Phil\Spaces\Tab;
use Symfony\Component\Clock\MockClock;

/**
 * The paths the page of a group takes on each request, over memory stores: the page itself for a member, and the
 * upcoming occurrences of a group that holds the most meetings it may, each weekly, over three months.
 */
#[\Phil\Bench\Attribute\Groups('groups-bundle')]
final readonly class GroupsBundleBench
{
    private GroupPages $pages;

    private Meetings $meetings;

    private string $groupId;

    private DateTimeImmutable $from;

    public function __construct()
    {
        $groupRepository = new InMemoryGroupRepository();
        $meetingRepository = new InMemoryMeetingRepository();
        $spaces = new Spaces(new ModuleRegistry([GroupModules::meetings(new Tab('group_meetings', 'Meetings'))]), new InMemorySpaceStore());
        $clock = new MockClock('2026-12-02 10:00:00 America/Toronto');
        $groups = new Groups($groupRepository, $meetingRepository, $spaces, new OpenCreationPolicy(), $clock, null, [GroupModules::MEETINGS]);
        $this->meetings = new Meetings($meetingRepository, $groupRepository, $groups, $clock);
        $this->pages = new GroupPages($groupRepository, $spaces);

        $group = $groups->create('organizer', 'club', 'Club');
        $this->groupId = $group->id();

        for ($member = 0; $member < 500; ++$member) {
            $groups->join($group->id(), 'member-'.$member);
        }

        $zone = new DateTimeZone('America/Toronto');
        $weekdays = ['MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU'];

        for ($meeting = 0; $meeting < Meetings::MAX_PER_GROUP; ++$meeting) {
            $start = new DateTimeImmutable(\sprintf('2026-01-%02d %02d:00', 1 + $meeting % 28, 8 + $meeting % 12), $zone);
            $this->meetings->schedule($group->id(), 'organizer', 'Meeting '.$meeting, $start, 'FREQ=WEEKLY;BYDAY='.$weekdays[$meeting % 7], 60);
        }

        $this->from = new DateTimeImmutable('2026-12-01', $zone);
    }

    #[Revs(100)]
    #[Iterations(5)]
    public function benchPage(): void
    {
        $this->pages->page('club', 'member-250');
    }

    #[Revs(20)]
    #[Iterations(5)]
    public function benchUpcoming(): void
    {
        $this->meetings->upcoming($this->groupId, 'member-250', $this->from, $this->from->modify('+3 months'), 20);
    }
}
