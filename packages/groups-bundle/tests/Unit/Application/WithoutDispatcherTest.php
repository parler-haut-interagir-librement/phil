<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use DateTimeZone;
use Phil\GroupsBundle\Application\GroupModules;
use Phil\GroupsBundle\Application\Groups;
use Phil\GroupsBundle\Application\Meetings;
use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Enum\JoinPolicy;
use Phil\GroupsBundle\Domain\Enum\Visibility;
use Phil\GroupsBundle\Domain\Exception\ActionNotAllowed;
use Phil\GroupsBundle\Domain\Exception\MembershipRefused;
use Phil\GroupsBundle\Domain\Model\Attendance;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Domain\Model\Membership;
use Phil\GroupsBundle\Infrastructure\Policy\OpenCreationPolicy;
use Phil\GroupsBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\GroupsBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * The services work without an event dispatcher, and refuse the people who belong to no group.
 */
#[CoversClass(Groups::class)]
#[CoversClass(Meetings::class)]
final class WithoutDispatcherTest extends TestCase
{
    use AssertsThrown;

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('America/Toronto'));
    }

    public function testEveryChangeWorksWithoutDispatcher(): void
    {
        $world = new World();
        $groups = new Groups($world->groupRepository, $world->meetingRepository, $world->spaces, new OpenCreationPolicy(), $world->clock, null, [GroupModules::MEETINGS]);
        $meetings = new Meetings($world->meetingRepository, $world->groupRepository, $groups, $world->clock);

        $group = $groups->create('ana', 'chess', 'Chess', '', Visibility::Public, JoinPolicy::Request);
        $id = $group->id();
        $groups->revise($id, 'ana', 'chess', 'Chess club', '', Visibility::Public, JoinPolicy::Request);
        self::assertSame(MembershipRefused::class, $this->refusal(static fn (): Membership => $groups->approve($id, 'ana', 'ghost')));

        $groups->join($id, 'bo');
        self::assertSame('active', $groups->approve($id, 'ana', 'bo')->status()->value);
        $groups->invite($id, 'ana', 'cy');
        self::assertSame('active', $groups->join($id, 'cy')->status()->value);
        $groups->invite($id, 'ana', 'dee');
        $groups->changeRole($id, 'ana', 'bo', GroupRole::CoOrganizer);
        $groups->remove($id, 'ana', 'dee');
        $groups->leave($id, 'cy');

        $meeting = $meetings->schedule($id, 'ana', 'Weekly', $this->at('2026-12-01 19:00'));
        $meetings->reschedule($meeting->id(), 'ana', 'Weekly game', $this->at('2026-12-01 19:00'), null, 90, null);
        self::assertInstanceOf(Attendance::class, $meetings->record($meeting->id(), 'ana', $this->at('2026-12-01 19:00'), 'bo', true));
        $meetings->cancel($meeting->id(), 'ana');

        self::assertSame([], $groups->forgetMember('bo'));
        self::assertSame([$id], $groups->forgetMember('ana'));

        $other = $groups->create('ana', 'go', 'Go');
        $groups->delete($other->id(), 'ana');
        self::assertNull($world->groupRepository->find($other->id()));
    }

    private function refusal(callable $call): string
    {
        try {
            $call();
        } catch (Throwable $throwable) {
            return $throwable::class;
        }

        return 'none';
    }

    public function testAStrangerManagesNothing(): void
    {
        $world = new World();
        $group = $world->groups->create('ana', 'chess', 'Chess');
        $id = $group->id();

        self::assertThrown(ActionNotAllowed::class, 'Only an organizer of the group does that.', static fn (): Group => $world->groups->revise($id, 'ghost', 'chess', 'Chess', '', Visibility::Public, JoinPolicy::Open));
        self::assertThrown(ActionNotAllowed::class, 'Only an organizer or a co-organizer manages', static fn (): Membership => $world->groups->invite($id, 'ghost', 'bo'));
        self::assertThrown(MembershipRefused::class, 'The person has no request waiting in the group.', static fn (): Membership => $world->groups->approve($id, 'ana', 'ghost'));
        self::assertThrown(MembershipRefused::class, 'Only an active member is given a role.', static fn (): Membership => $world->groups->changeRole($id, 'ana', 'ghost', GroupRole::CoOrganizer));
        self::assertThrown(MembershipRefused::class, 'The person has no membership in the group.', static fn () => $world->groups->remove($id, 'ana', 'ghost'));
        self::assertThrown(MembershipRefused::class, 'The person has no membership in the group.', static fn () => $world->groups->leave($id, 'ghost'));
        self::assertNull($world->groups->roleOf($id, 'ghost'));
        self::assertSame([], $world->pages->requests($id, 'ghost'));
    }
}
