<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Domain\Exception\ActionNotAllowed;
use Phil\IdeasBundle\Domain\Identifier;
use Phil\Ranking\Entry;

/**
 * An idea submitted to a board: its author, title and text, its public status, the count of its supports, its official
 * response, and the instant its supports first reached the board's response threshold. A merged idea keeps its row,
 * pointing to the idea it duplicates, so that its address still leads somewhere. The Hot key of phil/ranking is stored
 * with the instant it was computed at and the instant after which it stays zero, so that a batch refreshes only the
 * keys still decaying.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_ideas_idea_hot', columns: ['board', 'merged_into', 'hot_key'])]
#[ORM\Index(name: 'phil_ideas_idea_top', columns: ['board', 'merged_into', 'supports'])]
#[ORM\Index(name: 'phil_ideas_idea_active', columns: ['board', 'merged_into', 'last_activity_at'])]
#[ORM\Index(name: 'phil_ideas_idea_status', columns: ['board', 'status'])]
#[ORM\Index(name: 'phil_ideas_idea_author', columns: ['author'])]
#[ORM\Index(name: 'phil_ideas_idea_refresh', columns: ['key_refreshed_at'])]
final class Idea
{
    public const string TABLE = 'phil_ideas_idea';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 26, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'board', length: Identifier::MAX_BOARD_LENGTH)]
    private string $board;

    #[ORM\Column(name: 'author', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $author;

    #[ORM\Column(name: 'title', length: Identifier::MAX_TITLE_LENGTH)]
    private string $title;

    #[ORM\Column(name: 'body', type: 'text')]
    private string $body;

    #[ORM\Column(name: 'status', length: 16)]
    private string $status = IdeaStatus::Open->value;

    #[ORM\Column(name: 'supports', type: 'integer')]
    private int $supports = 0;

    #[ORM\Column(name: 'edited_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $editedAt = null;

    #[ORM\Column(name: 'last_activity_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $lastActivityAt;

    #[ORM\Column(name: 'response', type: 'text', nullable: true)]
    private ?string $response = null;

    #[ORM\Column(name: 'responded_by', length: Identifier::MAX_MEMBER_LENGTH, nullable: true)]
    private ?string $respondedBy = null;

    #[ORM\Column(name: 'responded_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $respondedAt = null;

    #[ORM\Column(name: 'threshold_reached_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $thresholdReachedAt = null;

    #[ORM\Column(name: 'merged_into', length: 26, nullable: true, options: ['fixed' => true])]
    private ?string $mergedInto = null;

    #[ORM\Column(name: 'hot_key', type: 'float')]
    private float $hotKey = 0.0;

    #[ORM\Column(name: 'key_refreshed_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $keyRefreshedAt;

    #[ORM\Column(name: 'key_refresh_until', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $keyRefreshUntil;

    public function __construct(
        string $id,
        string $board,
        string $author,
        string $title,
        string $body,
        #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $createdAt,
    ) {
        $this->id = Identifier::id($id, 'idea');
        $this->board = Identifier::board($board);
        $this->author = Identifier::member($author);
        $this->title = Identifier::title($title);
        $this->body = Identifier::body($body);
        $this->lastActivityAt = $this->createdAt;
        $this->keyRefreshedAt = $this->createdAt;
        $this->keyRefreshUntil = $this->createdAt;
    }

    /**
     * Changes the title and the text.
     */
    public function revise(string $title, string $body, DateTimeImmutable $at): void
    {
        $this->title = Identifier::title($title);
        $this->body = Identifier::body($body);
        $this->editedAt = $at;
    }

    /**
     * Gives the idea another public status. The merged status comes only from a merge, a merged idea keeps its own,
     * and the same status twice is refused.
     *
     * @throws ActionNotAllowed
     */
    public function moveTo(IdeaStatus $status, DateTimeImmutable $at): void
    {
        if (null !== $this->mergedInto) {
            throw ActionNotAllowed::because('A merged idea keeps its status.');
        }

        if (IdeaStatus::Merged === $status) {
            throw ActionNotAllowed::because('Only a merge gives an idea the merged status.');
        }

        if ($status->value === $this->status) {
            throw ActionNotAllowed::because(\sprintf('The idea is already %s.', $status->value));
        }

        $this->status = $status->value;
        $this->touch($at);
    }

    /**
     * Keeps the official response, which replaces the previous one.
     */
    public function respond(string $response, string $by, DateTimeImmutable $at): void
    {
        $this->response = Identifier::response($response);
        $this->respondedBy = Identifier::member($by);
        $this->respondedAt = $at;
        $this->touch($at);
    }

    /**
     * Takes the count of supports read again from the store.
     */
    public function countSupports(int $supports): void
    {
        $this->supports = max(0, $supports);
    }

    /**
     * Marks the instant of an activity: a support, a status, a response.
     */
    public function touch(DateTimeImmutable $at): void
    {
        $this->lastActivityAt = max($this->lastActivityAt, $at);
    }

    /**
     * Marks the first instant the supports reached the threshold, and tells whether it is now.
     */
    public function reachThreshold(int $threshold, DateTimeImmutable $at): bool
    {
        if ($this->thresholdReachedAt instanceof DateTimeImmutable || $this->supports < $threshold) {
            return false;
        }

        $this->thresholdReachedAt = $at;

        return true;
    }

    /**
     * Leaves a pointer to the idea this one duplicates, and nothing else to list.
     */
    public function mergeInto(string $ideaId, DateTimeImmutable $at): void
    {
        $this->mergedInto = Identifier::id($ideaId, 'idea');
        $this->status = IdeaStatus::Merged->value;
        $this->supports = 0;
        $this->hotKey = 0.0;
        $this->keyRefreshUntil = $this->keyRefreshedAt;
        $this->touch($at);
    }

    /**
     * Stores the Hot key computed at an instant, and the instant after which it stays zero.
     */
    public function rekey(float $hotKey, DateTimeImmutable $refreshedAt, DateTimeImmutable $refreshUntil): void
    {
        $this->hotKey = $hotKey;
        $this->keyRefreshedAt = $refreshedAt;
        $this->keyRefreshUntil = $refreshUntil;
    }

    /**
     * Gives the idea and the response of an erased member to a stand-in, and returns how many of its fields changed.
     */
    public function forget(string $member, string $replacement): int
    {
        $changed = 0;

        if ($this->author === $member) {
            $this->author = Identifier::member($replacement);
            ++$changed;
        }

        if ($this->respondedBy === $member) {
            $this->respondedBy = Identifier::member($replacement);
            ++$changed;
        }

        return $changed;
    }

    /**
     * What phil/ranking reads of the idea: its supports, its submission and its latest activity. No votes against.
     */
    public function entry(): Entry
    {
        return new Entry($this->id, $this->supports, 0, $this->createdAt, $this->lastActivityAt);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function board(): string
    {
        return $this->board;
    }

    public function author(): string
    {
        return $this->author;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function status(): IdeaStatus
    {
        return IdeaStatus::from($this->status);
    }

    public function supports(): int
    {
        return $this->supports;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function editedAt(): ?DateTimeImmutable
    {
        return $this->editedAt;
    }

    public function lastActivityAt(): DateTimeImmutable
    {
        return $this->lastActivityAt;
    }

    public function response(): ?string
    {
        return $this->response;
    }

    public function respondedBy(): ?string
    {
        return $this->respondedBy;
    }

    public function respondedAt(): ?DateTimeImmutable
    {
        return $this->respondedAt;
    }

    public function thresholdReachedAt(): ?DateTimeImmutable
    {
        return $this->thresholdReachedAt;
    }

    /**
     * Whether the supports reached the threshold and no response came since.
     */
    public function isAwaitingResponse(): bool
    {
        return $this->thresholdReachedAt instanceof DateTimeImmutable && !$this->respondedAt instanceof DateTimeImmutable;
    }

    public function mergedInto(): ?string
    {
        return $this->mergedInto;
    }

    public function hotKey(): float
    {
        return $this->hotKey;
    }

    public function keyRefreshedAt(): DateTimeImmutable
    {
        return $this->keyRefreshedAt;
    }

    public function keyRefreshUntil(): DateTimeImmutable
    {
        return $this->keyRefreshUntil;
    }
}
