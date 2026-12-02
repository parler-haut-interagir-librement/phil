<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit\Fixture;

use Phil\GroupsBundle\Application\Contract\GroupCreationPolicyInterface;
use Phil\GroupsBundle\Application\GroupModules;
use Phil\GroupsBundle\Application\GroupPages;
use Phil\GroupsBundle\Application\Groups;
use Phil\GroupsBundle\Application\Meetings;
use Phil\GroupsBundle\Infrastructure\Memory\InMemoryGroupRepository;
use Phil\GroupsBundle\Infrastructure\Memory\InMemoryMeetingRepository;
use Phil\GroupsBundle\Infrastructure\Policy\OpenCreationPolicy;
use Phil\Spaces\InMemorySpaceStore;
use Phil\Spaces\ModuleDefinition;
use Phil\Spaces\ModuleRegistry;
use Phil\Spaces\Permission;
use Phil\Spaces\Spaces;
use Phil\Spaces\Tab;
use Symfony\Component\Clock\MockClock;

/**
 * Every service of the package over memory stores, a registry with the meetings and a forum module, and a clock that
 * stands still.
 */
final readonly class World
{
    public InMemoryGroupRepository $groupRepository;

    public InMemoryMeetingRepository $meetingRepository;

    public Spaces $spaces;

    public MockClock $clock;

    public RecordingDispatcher $events;

    public Groups $groups;

    public Meetings $meetings;

    public GroupPages $pages;

    /**
     * @param list<string> $defaultModules
     */
    public function __construct(?GroupCreationPolicyInterface $creation = null, array $defaultModules = [GroupModules::MEETINGS], string $now = '2026-12-02 10:00:00 America/Toronto')
    {
        $this->groupRepository = new InMemoryGroupRepository();
        $this->meetingRepository = new InMemoryMeetingRepository();
        $this->spaces = new Spaces(new ModuleRegistry([
            GroupModules::meetings(new Tab('group_meetings', 'Meetings')),
            new ModuleDefinition('forum', 'Forum', kinds: ['group'], permissions: [new Permission('forum.post', ['member', 'co_organizer', 'organizer'])], tab: new Tab('group_forum', 'Forum', before: ['meetings'])),
        ]), new InMemorySpaceStore());
        $this->clock = new MockClock($now);
        $this->events = new RecordingDispatcher();
        $this->groups = new Groups($this->groupRepository, $this->meetingRepository, $this->spaces, $creation ?? new OpenCreationPolicy(), $this->clock, $this->events, $defaultModules);
        $this->meetings = new Meetings($this->meetingRepository, $this->groupRepository, $this->groups, $this->clock, $this->events);
        $this->pages = new GroupPages($this->groupRepository, $this->spaces);
    }
}
