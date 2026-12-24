<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\RoadmapBundle\Domain\Identifier;

/**
 * An idea of phil/ideas-bundle linked to a roadmap item. The idea is the key: it belongs to one item at most, which
 * the database keeps when two editors link it at once. Who linked it is kept, and given to the stand-in when that
 * member is erased.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_roadmap_link_item', columns: ['item_id', 'linked_at'])]
#[ORM\Index(name: 'phil_roadmap_link_member', columns: ['linked_by'])]
final class IdeaLink
{
    public const string TABLE = 'phil_roadmap_link';

    #[ORM\Id]
    #[ORM\Column(name: 'idea_id', length: 26, options: ['fixed' => true])]
    private string $ideaId;

    #[ORM\Column(name: 'item_id', length: 26, options: ['fixed' => true])]
    private string $itemId;

    #[ORM\Column(name: 'linked_by', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $linkedBy;

    public function __construct(
        string $ideaId,
        string $itemId,
        string $linkedBy,
        #[ORM\Column(name: 'linked_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $linkedAt,
    ) {
        $this->ideaId = Identifier::id($ideaId, 'idea');
        $this->itemId = Identifier::id($itemId, 'item');
        $this->linkedBy = Identifier::member($linkedBy);
    }

    /**
     * Gives the link of an erased member to a stand-in, and returns 1 when they made it, 0 otherwise.
     */
    public function forget(string $member, string $replacement): int
    {
        if ($this->linkedBy !== $member) {
            return 0;
        }

        $this->linkedBy = Identifier::member($replacement);

        return 1;
    }

    public function ideaId(): string
    {
        return $this->ideaId;
    }

    public function itemId(): string
    {
        return $this->itemId;
    }

    public function linkedBy(): string
    {
        return $this->linkedBy;
    }

    public function linkedAt(): DateTimeImmutable
    {
        return $this->linkedAt;
    }
}
