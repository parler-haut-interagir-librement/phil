<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\ForumBundle\Domain\Enum\Visibility;
use Phil\ForumBundle\Domain\Identifier;
use Phil\Ranking\Entry;

/**
 * A reply in a thread. It keeps the post it answers, even when a split or a merge sets it in another thread, or when
 * that post is gone: the parent is what its author meant, and the page decides how to show it.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_forum_post_thread', columns: ['thread_id', 'created_at'])]
#[ORM\Index(name: 'phil_forum_post_author', columns: ['author', 'created_at'])]
final class Post
{
    public const string TABLE = 'phil_forum_post';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 26, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'thread_id', length: 26, options: ['fixed' => true])]
    private string $threadId;

    #[ORM\Column(name: 'author', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $author;

    #[ORM\Column(name: 'body', type: 'text')]
    private string $body;

    #[ORM\Column(name: 'parent_id', length: 26, nullable: true, options: ['fixed' => true])]
    private ?string $parentId;

    #[ORM\Column(name: 'edited_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $editedAt = null;

    #[ORM\Column(name: 'upvotes', type: 'integer')]
    private int $upvotes = 0;

    #[ORM\Column(name: 'visibility', length: 16)]
    private string $visibility = Visibility::Visible->value;

    public function __construct(string $id, string $threadId, string $author, string $body, ?string $parentId, #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $createdAt)
    {
        $this->id = Identifier::id($id, 'post');
        $this->threadId = Identifier::id($threadId, 'thread');
        $this->author = Identifier::member($author);
        $this->body = Identifier::body($body);
        $this->parentId = null === $parentId ? null : Identifier::id($parentId, 'post');
    }

    public function revise(string $body, DateTimeImmutable $at): void
    {
        $this->body = Identifier::body($body);
        $this->editedAt = $at;
    }

    public function moveTo(string $threadId): void
    {
        $this->threadId = Identifier::id($threadId, 'thread');
    }

    public function countVotes(int $upvotes): void
    {
        $this->upvotes = max(0, $upvotes);
    }

    public function show(Visibility $visibility): void
    {
        $this->visibility = $visibility->value;
    }

    /**
     * Gives the post of an erased member to a stand-in, and tells whether they wrote it.
     */
    public function forget(string $member, string $replacement): bool
    {
        if ($this->author !== $member) {
            return false;
        }

        $this->author = Identifier::member($replacement);

        return true;
    }

    /**
     * What phil/ranking reads of the post: its votes and its publication. No votes against.
     */
    public function entry(): Entry
    {
        return new Entry($this->id, $this->upvotes, 0, $this->createdAt);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function threadId(): string
    {
        return $this->threadId;
    }

    public function author(): string
    {
        return $this->author;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function parentId(): ?string
    {
        return $this->parentId;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function editedAt(): ?DateTimeImmutable
    {
        return $this->editedAt;
    }

    public function upvotes(): int
    {
        return $this->upvotes;
    }

    public function visibility(): Visibility
    {
        return Visibility::from($this->visibility);
    }

    public function isHidden(): bool
    {
        return Visibility::Hidden->value === $this->visibility;
    }
}
