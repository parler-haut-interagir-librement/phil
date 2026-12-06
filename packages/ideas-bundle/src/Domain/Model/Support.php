<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\IdeasBundle\Domain\Identifier;

/**
 * One member's support of an idea: at most one per member and idea, never against. It is active while the idea is
 * considered, and only active supports count against the member's budget on the board.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_ideas_support_budget', columns: ['member', 'board', 'active'])]
final class Support
{
    public const string TABLE = 'phil_ideas_support';

    #[ORM\Id]
    #[ORM\Column(name: 'idea_id', length: 26, options: ['fixed' => true])]
    private string $ideaId;

    #[ORM\Id]
    #[ORM\Column(name: 'member', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $member;

    #[ORM\Column(name: 'board', length: Identifier::MAX_BOARD_LENGTH)]
    private string $board;

    public function __construct(
        string $ideaId,
        string $board,
        string $member,
        #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $createdAt,
        #[ORM\Column(name: 'active', type: 'boolean')]
        private bool $active = true,
    ) {
        $this->ideaId = Identifier::id($ideaId, 'idea');
        $this->board = Identifier::board($board);
        $this->member = Identifier::member($member);
    }

    /**
     * Makes the support count against the budget, or not.
     */
    public function activate(bool $active): void
    {
        $this->active = $active;
    }

    public function ideaId(): string
    {
        return $this->ideaId;
    }

    public function board(): string
    {
        return $this->board;
    }

    public function member(): string
    {
        return $this->member;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isActive(): bool
    {
        return $this->active;
    }
}
