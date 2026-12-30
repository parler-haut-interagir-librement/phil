<?php

declare(strict_types=1);

namespace Phil\CommentsBundle\Domain\Model;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;
use Override;
use Phil\CommentsBundle\Domain\Exception\InvalidComment;
use Phil\CommentsBundle\Domain\ValueObject\Member;
use Phil\DoctrineBehaviours\Contract\AttributedVersion;
use Phil\DoctrineBehaviours\VersionableEntity;
use Phil\Resource\ResourceReference;

/**
 * One message of a thread: its author, a plain text — never HTML —, when it was written and last edited.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(columns: ['thread'])]
final class Comment implements AttributedVersion
{
    use VersionableEntity;

    public const string TABLE = 'phil_comment';

    public const int MAX_BODY = 10000;

    #[ORM\Column(name: 'body', type: 'text')]
    private string $body;

    #[ORM\Column(name: 'edited_at', nullable: true)]
    private ?DateTimeImmutable $editedAt = null;

    #[ORM\Column(name: 'edited_by', length: 320, nullable: true)]
    private ?string $editedBy = null;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36)]
        public readonly string $id,
        #[ORM\Column(name: 'thread', length: 36)]
        public readonly string $thread,
        #[ORM\Column(name: 'author', length: 320)]
        private string $author,
        string $body,
        #[ORM\Column(name: 'created_at')]
        // Not readonly: reading the row again, as an edit does, gives another object.
        private DateTimeImmutable $createdAt,
    ) {
        $this->body = $this->checked($body);
    }

    /**
     * @throws InvalidComment when the identifier is not 1 to 36 characters, the body, trimmed, not 1 to 10000, or the
     *                        author named by an email address
     */
    public static function write(string $id, Thread $thread, ResourceReference $author, string $body, DateTimeImmutable $now): self
    {
        if ('' === $id || \strlen($id) > 36) {
            throw InvalidComment::because('A comment is identified by 1 to 36 characters.');
        }

        return new self($id, $thread->id, Member::reference($author), $body, new DateTimeImmutable('@'.$now->getTimestamp()));
    }

    public function author(): ResourceReference
    {
        return ResourceReference::fromString($this->author);
    }

    public function isBy(ResourceReference $author): bool
    {
        return $this->author === $author->toString();
    }

    public function body(): string
    {
        return $this->body;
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
     * Who edited the text last; null when nobody did, or before the bundle kept it.
     */
    public function editedBy(): ?ResourceReference
    {
        return null === $this->editedBy ? null : ResourceReference::fromString($this->editedBy);
    }

    /**
     * Changes the text, and tells whether it came out different; the same text leaves no mention of an edit.
     *
     * @param bool $quietly whether the change is a correction that leaves no mention either
     *
     * @throws InvalidComment when the body, trimmed, is not 1 to 10000 characters, or the editor is named by an email
     *                        address
     */
    public function edit(string $body, ResourceReference $by, DateTimeImmutable $now, bool $quietly = false): bool
    {
        $editor = Member::reference($by);
        $body = $this->checked($body);

        if ($body === $this->body) {
            return false;
        }

        $this->body = $body;

        if (!$quietly) {
            $this->editedAt = new DateTimeImmutable('@'.$now->getTimestamp());
            $this->editedBy = $editor;
        }

        return true;
    }

    /**
     * Gives the comment of an erased member to a stand-in, and tells whether they wrote it; what they edited goes to
     * the stand-in too.
     */
    public function forget(ResourceReference $member, ResourceReference $standIn): bool
    {
        if ($this->editedBy === $member->toString()) {
            $this->editedBy = $standIn->toString();
        }

        if (!$this->isBy($member)) {
            return false;
        }

        $this->author = $standIn->toString();

        return true;
    }

    #[Override]
    public function versionSubjectId(): string
    {
        return $this->id;
    }

    /**
     * Who wrote the text as it is: the last to edit it, or the author.
     */
    #[Override]
    public function versionAuthor(): string
    {
        return $this->editedBy ?? $this->author;
    }

    #[Override]
    public function versionedState(): array
    {
        return ['body' => $this->body, 'editedAt' => $this->editedAt?->setTimezone(new DateTimeZone('UTC'))->format(DateTimeInterface::ATOM)];
    }

    #[Override]
    public function applyVersionedState(array $state): void
    {
        if (\is_string($state['body'] ?? null)) {
            $this->body = $this->checked($state['body']);
        }
    }

    private function checked(string $body): string
    {
        $body = trim($body);

        if ('' === $body || !mb_check_encoding($body, 'UTF-8') || mb_strlen($body) > self::MAX_BODY) {
            throw InvalidComment::because(\sprintf('A comment is a UTF-8 text of 1 to %d characters.', self::MAX_BODY));
        }

        return $body;
    }
}
