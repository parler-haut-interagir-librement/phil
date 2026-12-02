<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit\Application;

use Phil\GroupsBundle\Application\GroupPage;
use Phil\GroupsBundle\Application\GroupPages;
use Phil\GroupsBundle\Application\Groups;
use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Enum\JoinPolicy;
use Phil\GroupsBundle\Domain\Enum\Visibility;
use Phil\GroupsBundle\Domain\Exception\GroupNotFound;
use Phil\GroupsBundle\Domain\Exception\InvalidGroup;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Domain\Model\Membership;
use Phil\GroupsBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\GroupsBundle\Tests\Unit\Fixture\World;
use Phil\Spaces\SpaceTab;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GroupPages::class)]
#[CoversClass(GroupPage::class)]
final class GroupPagesTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    private function group(string $slug, Visibility $visibility, JoinPolicy $joinPolicy = JoinPolicy::Open, string $name = 'Club'): Group
    {
        return $this->world->groups->create('ana', $slug, $name, '', $visibility, $joinPolicy);
    }

    /**
     * @param list<SpaceTab> $tabs
     *
     * @return list<string>
     */
    private function tabs(array $tabs): array
    {
        return array_map(static fn (SpaceTab $tab): string => $tab->module, $tabs);
    }

    public function testThePageOfAPrivateGroup(): void
    {
        $group = $this->group('chess', Visibility::Private, JoinPolicy::Request);
        $this->world->spaces->enable(Groups::space($group->id()), 'forum');
        $this->world->groups->join($group->id(), 'bo');

        $visitor = $this->world->pages->page('chess', null);
        self::assertSame($group, $visitor->group);
        self::assertNull($visitor->membership);
        self::assertNull($visitor->role());
        self::assertFalse($visitor->contentVisible);
        self::assertSame([], $visitor->tabs);
        self::assertSame(1, $visitor->memberCount);
        self::assertTrue($visitor->canJoin());
        self::assertFalse($visitor->managesMembers());

        $asked = $this->world->pages->page('chess', 'bo');
        self::assertNotNull($asked->membership);
        self::assertNull($asked->role());
        self::assertFalse($asked->contentVisible);
        self::assertFalse($asked->canJoin());

        $organizer = $this->world->pages->page('chess', 'ana');
        self::assertSame(GroupRole::Organizer, $organizer->role());
        self::assertTrue($organizer->contentVisible);
        self::assertSame(['forum', 'meetings'], $this->tabs($organizer->tabs));
        self::assertTrue($organizer->managesMembers());
        self::assertFalse($organizer->canJoin());
    }

    public function testThePageOfAPublicGroupShowsItsContent(): void
    {
        $this->group('go', Visibility::Public);

        $page = $this->world->pages->page('go', null);

        self::assertTrue($page->contentVisible);
        self::assertSame(['meetings'], $this->tabs($page->tabs));
    }

    public function testAnInvitedPersonMayJoin(): void
    {
        $group = $this->group('go', Visibility::Secret, JoinPolicy::Invitation);

        self::assertFalse($this->world->pages->page('go', 'ana')->canJoin());
        $this->world->groups->invite($group->id(), 'ana', 'bo');

        $page = $this->world->pages->page('go', 'bo');
        self::assertTrue($page->canJoin());
        self::assertFalse($page->contentVisible);
    }

    public function testAGroupOnInvitationIsNotJoinedFromItsPage(): void
    {
        $this->group('go', Visibility::Public, JoinPolicy::Invitation);

        self::assertFalse($this->world->pages->page('go', 'bo')->canJoin());
    }

    public function testASecretGroupIsNotFound(): void
    {
        $this->group('go', Visibility::Secret);

        self::assertThrown(GroupNotFound::class, 'No group "go" was found.', fn (): GroupPage => $this->world->pages->page('go', 'bo'));
    }

    public function testAnUnknownSlugIsNotFound(): void
    {
        $this->expectException(GroupNotFound::class);

        $this->world->pages->page('nothing', null);
    }

    public function testTheDirectory(): void
    {
        $this->group('b', Visibility::Private, name: 'Bridge');
        $this->group('a', Visibility::Public, name: 'Archery');
        $this->group('u', Visibility::Unlisted, name: 'Unlisted');
        $this->group('s', Visibility::Secret, name: 'Secret');

        self::assertSame(['a', 'b'], array_map(static fn (Group $group): string => $group->slug(), $this->world->pages->directory()));
        self::assertSame(['b'], array_map(static fn (Group $group): string => $group->slug(), $this->world->pages->directory(1, 1)));

        $this->expectException(InvalidGroup::class);
        $this->world->pages->directory(0);
    }

    public function testTheMembers(): void
    {
        $group = $this->group('chess', Visibility::Private);
        $this->world->groups->join($group->id(), 'bo');
        $this->world->clock->modify('+1 hour');
        $this->world->groups->join($group->id(), 'cy');
        $this->world->groups->changeRole($group->id(), 'ana', 'cy', GroupRole::CoOrganizer);

        $members = static fn (array $rows): array => array_map(static fn (Membership $row): string => $row->member(), $rows);
        self::assertSame(['ana', 'cy', 'bo'], $members($this->world->pages->members($group->id(), 'bo')));
        self::assertSame(['cy'], $members($this->world->pages->members($group->id(), 'bo', 1, 1)));

        try {
            $this->world->pages->members($group->id(), null);
            self::fail('A visitor does not see the members of a private group.');
        } catch (GroupNotFound) {
        }

        $this->expectException(InvalidGroup::class);
        $this->world->pages->members($group->id(), 'bo', 201);
    }

    public function testTheMembersOfAnUnknownGroup(): void
    {
        $this->expectException(GroupNotFound::class);

        $this->world->pages->members('01JKGRP0000000000000000000', null);
    }

    public function testTheRequestsAreForManagers(): void
    {
        $group = $this->group('chess', Visibility::Public, JoinPolicy::Request);
        $this->world->groups->join($group->id(), 'bo');
        $this->world->clock->modify('+1 hour');
        $this->world->groups->join($group->id(), 'cy');

        $members = static fn (array $rows): array => array_map(static fn (Membership $row): string => $row->member(), $rows);
        self::assertSame(['bo', 'cy'], $members($this->world->pages->requests($group->id(), 'ana')));
        self::assertSame(['cy'], $members($this->world->pages->requests($group->id(), 'ana', 1, 1)));
        self::assertSame([], $this->world->pages->requests($group->id(), 'bo'));
        self::assertSame([], $this->world->pages->requests($group->id(), 'dee'));

        $this->expectException(InvalidGroup::class);
        $this->world->pages->requests($group->id(), 'ana', 10, -1);
    }
}
