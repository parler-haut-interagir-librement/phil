<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Application;

use Phil\GroupsBundle\Domain\Contract\GroupRepositoryInterface;
use Phil\GroupsBundle\Domain\Exception\GroupNotFound;
use Phil\GroupsBundle\Domain\Exception\InvalidGroup;
use Phil\GroupsBundle\Domain\GroupAccess;
use Phil\GroupsBundle\Domain\Identifier;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Domain\Model\Membership;
use Phil\Spaces\Spaces;

/**
 * What the page of a group and the directory read: the group as the person sees it, with the tabs of its space.
 */
final readonly class GroupPages
{
    public function __construct(
        private GroupRepositoryInterface $groups,
        private Spaces $spaces,
    ) {
    }

    /**
     * The page of a group by its slug, for a person, or null for a visitor who is signed out.
     *
     * @throws GroupNotFound when no group goes by the slug, or the group is secret and the person neither a member nor
     *                       invited
     * @throws InvalidGroup  when the slug or the person breaks its rule
     */
    public function page(string $slug, ?string $viewer): GroupPage
    {
        $group = $this->groups->findBySlug(Identifier::slug($slug)) ?? throw GroupNotFound::named($slug);
        $membership = null === $viewer ? null : $this->groups->membership($group->id(), Identifier::member($viewer));

        if (!GroupAccess::seesCard($group, $membership)) {
            throw GroupNotFound::named($slug);
        }

        $contentVisible = GroupAccess::seesContent($group, $membership);

        return new GroupPage(
            $group,
            $membership,
            $contentVisible,
            $contentVisible ? $this->spaces->view(Groups::space($group->id()))->tabs() : [],
            $this->groups->countMembers($group->id()),
        );
    }

    /**
     * The groups the directory lists — public and private — by name.
     *
     * @return list<Group>
     */
    public function directory(int $limit = 50, int $offset = 0): array
    {
        Identifier::page($limit, $offset);

        return $this->groups->listed($limit, $offset);
    }

    /**
     * The active members of a group, organizers first, for a person who sees its content.
     *
     * @return list<Membership>
     *
     * @throws GroupNotFound when the person does not see the content of the group
     */
    public function members(string $groupId, ?string $viewer, int $limit = 50, int $offset = 0): array
    {
        Identifier::page($limit, $offset);
        $group = $this->groups->find(Identifier::id($groupId, 'group')) ?? throw GroupNotFound::named($groupId);
        $membership = null === $viewer ? null : $this->groups->membership($group->id(), Identifier::member($viewer));

        if (!GroupAccess::seesContent($group, $membership)) {
            throw GroupNotFound::named($groupId);
        }

        return $this->groups->members($group->id(), $limit, $offset);
    }

    /**
     * The requests waiting for approval, for an organizer or a co-organizer; an empty list for anyone else.
     *
     * @return list<Membership>
     */
    public function requests(string $groupId, string $viewer, int $limit = 50, int $offset = 0): array
    {
        Identifier::page($limit, $offset);
        $groupId = Identifier::id($groupId, 'group');

        if (true !== $this->groups->membership($groupId, Identifier::member($viewer))?->managesMembers()) {
            return [];
        }

        return $this->groups->requests($groupId, $limit, $offset);
    }
}
