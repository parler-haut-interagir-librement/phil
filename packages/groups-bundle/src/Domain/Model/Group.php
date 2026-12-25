<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\GroupsBundle\Domain\Enum\JoinPolicy;
use Phil\GroupsBundle\Domain\Enum\Visibility;
use Phil\GroupsBundle\Domain\Identifier;

/**
 * A group of members: a club, a table, a team. It keeps its identifier, its creator and its creation date; its slug,
 * name, description, visibility and way of joining change by `revise()`.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'phil_groups_group_slug', columns: ['slug'])]
final class Group
{
    public const string TABLE = 'phil_groups_group';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 26, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'slug', length: Identifier::MAX_SLUG_LENGTH)]
    private string $slug;

    #[ORM\Column(name: 'name', length: Identifier::MAX_NAME_LENGTH)]
    private string $name;

    #[ORM\Column(name: 'description', type: 'text')]
    private string $description;

    #[ORM\Column(name: 'visibility', length: 16)]
    private string $visibility;

    #[ORM\Column(name: 'join_policy', length: 16)]
    private string $joinPolicy;

    #[ORM\Column(name: 'created_by', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $createdBy;

    public function __construct(string $id, string $slug, string $name, string $description, Visibility $visibility, JoinPolicy $joinPolicy, string $createdBy, #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
        private DateTimeImmutable $createdAt)
    {
        $this->id = Identifier::id($id, 'group');
        $this->createdBy = Identifier::member($createdBy);
        $this->revise($slug, $name, $description, $visibility, $joinPolicy);
    }

    public function revise(string $slug, string $name, string $description, Visibility $visibility, JoinPolicy $joinPolicy): void
    {
        $this->slug = Identifier::slug($slug);
        $this->name = Identifier::line($name, Identifier::MAX_NAME_LENGTH, 'group name');
        $this->description = Identifier::description($description);
        $this->visibility = $visibility->value;
        $this->joinPolicy = $joinPolicy->value;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function slug(): string
    {
        return $this->slug;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function description(): string
    {
        return $this->description;
    }

    public function visibility(): Visibility
    {
        return Visibility::from($this->visibility);
    }

    public function joinPolicy(): JoinPolicy
    {
        return JoinPolicy::from($this->joinPolicy);
    }

    public function createdBy(): string
    {
        return $this->createdBy;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Names someone else as the creator, when this member created the group.
     */
    public function replaceMember(string $member, string $replacement): bool
    {
        if ($member !== $this->createdBy) {
            return false;
        }

        $this->createdBy = Identifier::member($replacement);

        return true;
    }
}
