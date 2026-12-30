<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Model;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Override;
use Phil\DoctrineBehaviours\Contract\AttributedVersion;
use Phil\DoctrineBehaviours\VersionableEntity;
use Phil\ForumBundle\Domain\Enum\TimerAction;
use Phil\ForumBundle\Domain\Enum\Visibility;
use Phil\ForumBundle\Domain\Exception\InvalidForum;
use Phil\ForumBundle\Domain\Identifier;
use Phil\Ranking\Entry;

/**
 * A thread of a forum, of a single kind: a title with a link, a text, or both. It keeps its identifier, author and
 * publication; it is pinned, closed to replies, archived, hidden by a moderator, slowed down apart from its forum, and
 * carries one timer at most. A thread merged into another keeps its row, pointing to the other, so that its address
 * still leads somewhere. The Hot key of phil/ranking is stored with the instant it was computed at and the instant
 * after which it stays zero, so that a batch refreshes only the keys still decaying.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_forum_thread_latest', columns: ['forum_key', 'pinned', 'last_activity_at'])]
#[ORM\Index(name: 'phil_forum_thread_hot', columns: ['forum_key', 'pinned', 'hot_key'])]
#[ORM\Index(name: 'phil_forum_thread_author', columns: ['author', 'created_at'])]
#[ORM\Index(name: 'phil_forum_thread_timer', columns: ['timer_at'])]
#[ORM\Index(name: 'phil_forum_thread_refresh', columns: ['key_refreshed_at'])]
final class Thread implements AttributedVersion
{
    use VersionableEntity;

    public const string TABLE = 'phil_forum_thread';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 26, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'forum_key', length: Identifier::MAX_FORUM_LENGTH)]
    private string $forum;

    #[ORM\Column(name: 'author', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $author;

    #[ORM\Column(name: 'title', length: Identifier::MAX_TITLE_LENGTH)]
    private string $title;

    #[ORM\Column(name: 'link', length: Identifier::MAX_LINK_LENGTH, nullable: true)]
    private ?string $link;

    #[ORM\Column(name: 'body', type: Types::TEXT, nullable: true)]
    private ?string $body;

    /** @var list<string> */
    #[ORM\Column(name: 'tags', type: Types::JSON)]
    private array $tags;

    #[ORM\Column(name: 'edited_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $editedAt = null;

    #[ORM\Column(name: 'edited_by', length: Identifier::MAX_MEMBER_LENGTH, nullable: true)]
    private ?string $editedBy = null;

    #[ORM\Column(name: 'last_activity_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $lastActivityAt;

    #[ORM\Column(name: 'reply_count', type: Types::INTEGER)]
    private int $replyCount = 0;

    #[ORM\Column(name: 'upvotes', type: Types::INTEGER)]
    private int $upvotes = 0;

    #[ORM\Column(name: 'pinned', type: Types::BOOLEAN)]
    private bool $pinned = false;

    #[ORM\Column(name: 'closed_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $closedAt = null;

    #[ORM\Column(name: 'archived_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $archivedAt = null;

    #[ORM\Column(name: 'visibility', length: 16)]
    private string $visibility = Visibility::Visible->value;

    #[ORM\Column(name: 'slow_mode', type: Types::INTEGER, nullable: true)]
    private ?int $slowMode = null;

    #[ORM\Column(name: 'timer_action', length: 16, nullable: true)]
    private ?string $timerAction = null;

    #[ORM\Column(name: 'timer_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $timerAt = null;

    #[ORM\Column(name: 'merged_into', length: 26, nullable: true, options: ['fixed' => true])]
    private ?string $mergedInto = null;

    #[ORM\Column(name: 'hot_key', type: Types::FLOAT)]
    private float $hotKey = 0.0;

    #[ORM\Column(name: 'key_refreshed_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $keyRefreshedAt;

    #[ORM\Column(name: 'key_refresh_until', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $keyRefreshUntil;

    /**
     * @param list<string> $tags the tags, checked against the forum by the services
     */
    public function __construct(string $id, string $forum, string $author, string $title, ?string $link, ?string $body, array $tags, #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $createdAt)
    {
        $this->id = Identifier::id($id, 'thread');
        $this->forum = Identifier::forum($forum);
        $this->author = Identifier::member($author);
        $this->write($title, $link, $body, $tags);
        $this->lastActivityAt = $this->createdAt;
        $this->keyRefreshedAt = $this->createdAt;
        $this->keyRefreshUntil = $this->createdAt;
    }

    /**
     * Changes the title, the link, the text and the tags, and tells whether the title, the link or the text came out
     * different; new tags alone leave no mention of a revision.
     *
     * @param list<string> $tags
     * @param bool         $quietly whether the change is a correction that leaves no mention either
     */
    public function revise(string $title, ?string $link, ?string $body, array $tags, string $by, DateTimeImmutable $at, bool $quietly = false): bool
    {
        $by = Identifier::member($by);
        $former = [$this->title, $this->link, $this->body];
        $this->write($title, $link, $body, $tags);

        if ([$this->title, $this->link, $this->body] === $former) {
            return false;
        }

        if (!$quietly) {
            $this->editedAt = $at;
            $this->editedBy = $by;
        }

        return true;
    }

    /**
     * Takes the mention of the revision from the reply it replaces.
     */
    public function carryEdit(Post $from): void
    {
        $this->editedAt = $from->editedAt();
        $this->editedBy = $from->editedBy();
    }

    #[Override]
    public function versionSubjectId(): string
    {
        return $this->id;
    }

    /**
     * Who wrote the text as it is: the last to revise it, or the author.
     */
    #[Override]
    public function versionAuthor(): string
    {
        return $this->editedBy ?? $this->author;
    }

    #[Override]
    public function versionedState(): array
    {
        return ['title' => $this->title, 'link' => $this->link, 'body' => $this->body, 'editedAt' => $this->editedAt?->setTimezone(new DateTimeZone('UTC'))->format(DateTimeInterface::ATOM)];
    }

    /**
     * Puts a former text back, as a revision of whoever restores it.
     */
    #[Override]
    public function applyVersionedState(array $state): void
    {
        $text = static fn (string $field): ?string => \is_string($state[$field] ?? null) ? $state[$field] : null;
        $this->write($text('title') ?? $this->title, $text('link'), $text('body'), $this->tags);
    }

    /**
     * @param list<string> $tags
     */
    private function write(string $title, ?string $link, ?string $body, array $tags): void
    {
        $link = Identifier::link($link);
        $body = Identifier::optionalBody($body);

        if (null === $link && null === $body) {
            throw InvalidForum::because('A thread holds a link, a text or both.');
        }

        $title = Identifier::title($title);
        $this->tags = Identifier::tags($tags, Identifier::MAX_TAGS_PER_THREAD);
        $this->title = $title;
        $this->link = $link;
        $this->body = $body;
    }

    /**
     * Moves the thread to another forum with the tags that forum offers.
     *
     * @param list<string> $tags
     */
    public function moveTo(string $forum, array $tags): void
    {
        $this->forum = Identifier::forum($forum);
        $this->tags = Identifier::tags($tags, Identifier::MAX_TAGS_PER_THREAD);
    }

    /**
     * Counts the replies again, and takes the latest activity: the latest reply, or the publication without one.
     */
    public function countReplies(int $replies, ?DateTimeImmutable $latestReplyAt): void
    {
        $this->replyCount = max(0, $replies);
        $this->lastActivityAt = $latestReplyAt instanceof DateTimeImmutable && $latestReplyAt > $this->createdAt ? $latestReplyAt : $this->createdAt;
    }

    public function countVotes(int $upvotes): void
    {
        $this->upvotes = max(0, $upvotes);
    }

    public function pin(bool $pinned): void
    {
        $this->pinned = $pinned;
    }

    public function close(DateTimeImmutable $at): void
    {
        $this->closedAt ??= $at;
    }

    public function open(): void
    {
        $this->closedAt = null;
    }

    public function archive(DateTimeImmutable $at): void
    {
        $this->archivedAt ??= $at;
        $this->pinned = false;
        $this->clearTimer();
    }

    public function show(Visibility $visibility): void
    {
        $this->visibility = $visibility->value;
    }

    /**
     * The seconds between two replies of a member, apart from the forum's; the forum's when null.
     */
    public function slowDown(?int $seconds): void
    {
        if (null !== $seconds && ($seconds < 0 || $seconds > Forum::MAX_SLOW_MODE)) {
            throw InvalidForum::because(\sprintf('A slow mode is 0 to %d seconds.', Forum::MAX_SLOW_MODE));
        }

        $this->slowMode = $seconds;
    }

    public function schedule(TimerAction $action, DateTimeImmutable $at): void
    {
        $this->timerAction = $action->value;
        $this->timerAt = $at;
    }

    public function clearTimer(): void
    {
        $this->timerAction = null;
        $this->timerAt = null;
    }

    /**
     * Leaves a pointer to the thread this one was merged into, and nothing else to list. The title, the link and the
     * text go: their author could neither revise nor delete them here, and the reply made of the opening is theirs.
     */
    public function mergeInto(string $threadId): void
    {
        $this->mergedInto = Identifier::id($threadId, 'thread');
        $this->title = '';
        $this->link = null;
        $this->body = null;
        $this->replyCount = 0;
        $this->upvotes = 0;
        $this->pinned = false;
        $this->clearTimer();
        $this->keyRefreshUntil = $this->keyRefreshedAt;
        $this->hotKey = 0.0;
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
     * Gives the thread of an erased member to a stand-in, and tells whether they wrote it; what they revised
     * goes to the stand-in too.
     */
    public function forget(string $member, string $replacement): bool
    {
        if ($this->editedBy === $member) {
            $this->editedBy = Identifier::member($replacement);
        }

        if ($this->author !== $member) {
            return false;
        }

        $this->author = Identifier::member($replacement);

        return true;
    }

    /**
     * What phil/ranking reads of the thread: its votes, its publication and its latest reply. No votes against.
     */
    public function entry(): Entry
    {
        return new Entry($this->id, $this->upvotes, 0, $this->createdAt, $this->lastActivityAt);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function forum(): string
    {
        return $this->forum;
    }

    public function author(): string
    {
        return $this->author;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function link(): ?string
    {
        return $this->link;
    }

    public function body(): ?string
    {
        return $this->body;
    }

    /**
     * @return list<string>
     */
    public function tags(): array
    {
        return $this->tags;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function editedAt(): ?DateTimeImmutable
    {
        return $this->editedAt;
    }

    /**
     * Who revised the text last; null when nobody did, or before the bundle kept it.
     */
    public function editedBy(): ?string
    {
        return $this->editedBy;
    }

    public function lastActivityAt(): DateTimeImmutable
    {
        return $this->lastActivityAt;
    }

    public function replyCount(): int
    {
        return $this->replyCount;
    }

    public function upvotes(): int
    {
        return $this->upvotes;
    }

    public function isPinned(): bool
    {
        return $this->pinned;
    }

    public function isClosed(): bool
    {
        return $this->closedAt instanceof DateTimeImmutable;
    }

    public function closedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function isArchived(): bool
    {
        return $this->archivedAt instanceof DateTimeImmutable;
    }

    public function archivedAt(): ?DateTimeImmutable
    {
        return $this->archivedAt;
    }

    public function visibility(): Visibility
    {
        return Visibility::from($this->visibility);
    }

    public function isHidden(): bool
    {
        return Visibility::Hidden->value === $this->visibility;
    }

    public function slowMode(): ?int
    {
        return $this->slowMode;
    }

    public function timerAction(): ?TimerAction
    {
        return null === $this->timerAction ? null : TimerAction::from($this->timerAction);
    }

    public function timerAt(): ?DateTimeImmutable
    {
        return $this->timerAt;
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
