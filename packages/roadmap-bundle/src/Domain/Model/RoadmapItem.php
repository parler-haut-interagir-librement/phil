<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\RoadmapBundle\Domain\Enum\Horizon;
use Phil\RoadmapBundle\Domain\Enum\ItemState;
use Phil\RoadmapBundle\Domain\Exception\ActionNotAllowed;
use Phil\RoadmapBundle\Domain\Exception\InvalidRoadmapItem;
use Phil\RoadmapBundle\Domain\Identifier;

/**
 * An item of the public roadmap of a board: its title and summary, its column while it is open, and once closed the
 * release it shipped in, with the address of its notes, or the reason it was dropped. Its count is the sum of the
 * supports of the ideas linked to it, kept here so that a column sorts in SQL; the votes stay those of
 * phil/ideas-bundle. A shipped or dropped item keeps the column it left, which a reopening without a column gives back.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_roadmap_item_column', columns: ['board', 'state', 'horizon', 'supports'])]
#[ORM\Index(name: 'phil_roadmap_item_closed', columns: ['board', 'state', 'closed_at'])]
#[ORM\Index(name: 'phil_roadmap_item_author', columns: ['created_by'])]
final class RoadmapItem
{
    public const string TABLE = 'phil_roadmap_item';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 26, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'board', length: Identifier::MAX_BOARD_LENGTH)]
    private string $board;

    #[ORM\Column(name: 'title', length: Identifier::MAX_TITLE_LENGTH)]
    private string $title;

    #[ORM\Column(name: 'summary', type: 'text', nullable: true)]
    private ?string $summary;

    #[ORM\Column(name: 'horizon', length: 8)]
    private string $horizon;

    #[ORM\Column(name: 'state', length: 8)]
    private string $state = ItemState::Open->value;

    #[ORM\Column(name: 'supports', type: 'integer')]
    private int $supports = 0;

    #[ORM\Column(name: 'created_by', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $createdBy;

    #[ORM\Column(name: 'updated_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $updatedAt;

    #[ORM\Column(name: 'closed_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $closedAt = null;

    #[ORM\Column(name: 'release_name', length: Identifier::MAX_RELEASE_LENGTH, nullable: true)]
    private ?string $release = null;

    #[ORM\Column(name: 'release_url', length: Identifier::MAX_URL_LENGTH, nullable: true)]
    private ?string $releaseUrl = null;

    #[ORM\Column(name: 'reason', type: 'text', nullable: true)]
    private ?string $reason = null;

    public function __construct(
        string $id,
        string $board,
        string $title,
        ?string $summary,
        Horizon $horizon,
        string $createdBy,
        #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $createdAt,
    ) {
        $this->id = Identifier::id($id, 'item');
        $this->board = Identifier::board($board);
        $this->title = Identifier::title($title);
        $this->summary = $this->cleanSummary($summary);
        $this->horizon = $horizon->value;
        $this->createdBy = Identifier::member($createdBy);
        $this->updatedAt = $createdAt;
    }

    /**
     * Gives the item another title and summary; a null or blank summary removes it.
     */
    public function revise(string $title, ?string $summary, DateTimeImmutable $at): void
    {
        // Both checked before either is set: a refused value leaves the entity Doctrine tracks as it was.
        [$this->title, $this->summary] = [Identifier::title($title), $this->cleanSummary($summary)];
        $this->updatedAt = $at;
    }

    /**
     * Moves the open item to another column.
     *
     * @throws ActionNotAllowed when the item is closed or already in that column
     */
    public function moveTo(Horizon $horizon, DateTimeImmutable $at): void
    {
        $this->open('moved');

        if ($horizon->value === $this->horizon) {
            throw ActionNotAllowed::because(\sprintf('The item is already in the column "%s".', $horizon->value));
        }

        $this->horizon = $horizon->value;
        $this->updatedAt = $at;
    }

    /**
     * Closes the open item as shipped in a release, with the address of its notes when there is one.
     *
     * @throws ActionNotAllowed when the item is closed
     */
    public function ship(string $release, ?string $releaseUrl, DateTimeImmutable $at): void
    {
        $this->open('shipped');
        [$this->release, $this->releaseUrl] = [Identifier::release($release), null === $releaseUrl ? null : Identifier::url($releaseUrl)];
        $this->close(ItemState::Shipped, $at);
    }

    /**
     * Closes the open item as dropped, with its public reason.
     *
     * @throws ActionNotAllowed when the item is closed
     */
    public function drop(string $reason, DateTimeImmutable $at): void
    {
        $this->open('dropped');
        $this->reason = Identifier::text($reason, 'The reason of a dropped item');
        $this->close(ItemState::Dropped, $at);
    }

    /**
     * Brings a shipped or dropped item back to a column, the one it left when none is given; its release or its
     * reason is cleared.
     *
     * @throws ActionNotAllowed when the item is open
     */
    public function reopen(?Horizon $horizon, DateTimeImmutable $at): void
    {
        if (ItemState::Open->value === $this->state) {
            throw ActionNotAllowed::because('An open item is not reopened.');
        }

        $this->state = ItemState::Open->value;
        $this->horizon = ($horizon ?? $this->horizon())->value;
        $this->closedAt = null;
        $this->release = null;
        $this->releaseUrl = null;
        $this->reason = null;
        $this->updatedAt = $at;
    }

    /**
     * Keeps the sum of the supports of the linked ideas.
     */
    public function countSupports(int $supports): void
    {
        if ($supports < 0) {
            throw InvalidRoadmapItem::because('A count of supports is 0 or more.');
        }

        $this->supports = $supports;
    }

    /**
     * Gives the item of an erased member to a stand-in, and returns 1 when they created it, 0 otherwise.
     */
    public function forget(string $member, string $replacement): int
    {
        if ($this->createdBy !== $member) {
            return 0;
        }

        $this->createdBy = Identifier::member($replacement);

        return 1;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function board(): string
    {
        return $this->board;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function summary(): ?string
    {
        return $this->summary;
    }

    /**
     * The column of the item; for a closed item, the column it left.
     */
    public function horizon(): Horizon
    {
        return Horizon::from($this->horizon);
    }

    public function state(): ItemState
    {
        return ItemState::from($this->state);
    }

    public function isOpen(): bool
    {
        return ItemState::Open->value === $this->state;
    }

    public function supports(): int
    {
        return $this->supports;
    }

    public function createdBy(): string
    {
        return $this->createdBy;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * When the item shipped or was dropped; null while it is open.
     */
    public function closedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function release(): ?string
    {
        return $this->release;
    }

    public function releaseUrl(): ?string
    {
        return $this->releaseUrl;
    }

    public function reason(): ?string
    {
        return $this->reason;
    }

    private function cleanSummary(?string $summary): ?string
    {
        return null === $summary || '' === trim($summary) ? null : Identifier::text($summary, 'The summary of an item');
    }

    private function open(string $what): void
    {
        if (ItemState::Open->value !== $this->state) {
            throw ActionNotAllowed::because(\sprintf('A %s item is not %s.', $this->state, $what));
        }
    }

    private function close(ItemState $state, DateTimeImmutable $at): void
    {
        $this->state = $state->value;
        $this->closedAt = $at;
        $this->updatedAt = $at;
    }
}
