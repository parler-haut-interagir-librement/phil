<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Domain;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Phil\Url\Exception\UrlException;
use Phil\Url\Url;
use Phil\WebmentionBundle\Domain\Exception\InvalidStoredMention;
use Phil\WebmentionBundle\Domain\ValueObject\Author;
use Phil\WebmentionBundle\Domain\ValueObject\CommentLink;
use Phil\WebmentionBundle\Domain\ValueObject\Text;

/**
 * A Webmention received: a page of another site, the source, says it links to a page of this one, the target.
 *
 * A mention is received pending and due for verification. Its verification reads the source: the mention is then held
 * for a moderator or approved, with what its h-entry says — kind, author, excerpt, date —, or rejected when the source
 * does not answer or does not link to the target. Each new sending of the same pair makes it due again, and the next
 * verification updates it: a page that answers 410, or no longer links to a target where its mention was shown, makes
 * it gone. A moderator's decision, approved or refused, is kept by later verifications.
 *
 * A reply to another reply names its parent, the page its h-entry answers: the thread is rebuilt from it whatever order
 * the replies arrive in. A shown reply copied into phil/comments-bundle keeps the link to its comment.
 */
final readonly class Mention
{
    public const int MAX_CONTENT = 500;

    private function __construct(
        public string $id,
        public Url $source,
        public Url $target,
        public MentionStatus $status,
        public bool $due,
        public DateTimeImmutable $receivedAt,
        public ?DateTimeImmutable $verifiedAt = null,
        public MentionKind $kind = MentionKind::Mention,
        public ?Author $author = null,
        public string $content = '',
        public ?DateTimeImmutable $published = null,
        public ?Url $replyTo = null,
        public ?CommentLink $comment = null,
    ) {
    }

    /**
     * A mention just received, pending and due.
     */
    public static function received(string $id, Url $source, Url $target, DateTimeImmutable $now): self
    {
        return new self(self::checkedId($id), $source, $target, MentionStatus::Pending, true, $now);
    }

    /**
     * The same pair sent again: due for a new verification, its status kept until then.
     */
    public function resent(): self
    {
        return $this->with(due: true);
    }

    /**
     * The source links to the target: the facts of its h-entry, and the status the approval policy gives when no
     * moderator has decided yet. A parent that is the source itself is dropped: a page never answers itself. So is a date
     * outside the years 1 to 9999 in UTC, which the format of a stored date cannot read back.
     */
    public function verified(MentionKind $kind, ?Author $author, string $content, ?DateTimeImmutable $published, bool $approved, DateTimeImmutable $now, ?Url $replyTo = null): self
    {
        $status = $this->status->isDecided() ? $this->status : ($approved ? MentionStatus::Approved : MentionStatus::Held);
        $parent = $replyTo instanceof Url && !$replyTo->equals($this->source) ? $replyTo : null;

        return new self($this->id, $this->source, $this->target, $status, false, $this->receivedAt, $now, $kind, $author, Text::line($content, self::MAX_CONTENT), $this->storable($published), $parent, $this->comment);
    }

    /**
     * Whether this mention answers the page of the other: its parent is the other's source, and they are not the same.
     */
    public function answers(self $other): bool
    {
        return $this->id !== $other->id && $this->replyTo instanceof Url && $this->replyTo->equals($other->source);
    }

    /**
     * The comment this reply became in phil/comments-bundle, or none when it was deleted.
     */
    public function linkedTo(?CommentLink $comment): self
    {
        return new self($this->id, $this->source, $this->target, $this->status, $this->due, $this->receivedAt, $this->verifiedAt, $this->kind, $this->author, $this->content, $this->published, $this->replyTo, $comment);
    }

    /**
     * The source does not link to the target, or answers 410: gone when it was verified before, rejected otherwise.
     * A refused mention stays refused, without what its page said: the purge never erases it.
     */
    public function unlinked(bool $deleted, DateTimeImmutable $now): self
    {
        if (MentionStatus::Refused === $this->status) {
            return new self($this->id, $this->source, $this->target, $this->status, false, $this->receivedAt, $now, comment: $this->comment);
        }

        $status = $deleted || $this->verifiedAt instanceof DateTimeImmutable ? MentionStatus::Gone : MentionStatus::Rejected;

        return $this->with(status: $status, due: false, verifiedAt: $now);
    }

    /**
     * The source could not be read: a mention never verified is rejected, one verified before or refused by a
     * moderator keeps what it had.
     */
    public function unreachable(): self
    {
        return $this->with(status: $this->verifiedAt instanceof DateTimeImmutable || MentionStatus::Refused === $this->status ? $this->status : MentionStatus::Rejected, due: false);
    }

    /**
     * A moderator's decision: approved, or refused.
     */
    public function decided(bool $approved): self
    {
        return $this->with(status: $approved ? MentionStatus::Approved : MentionStatus::Refused);
    }

    /**
     * When the mention last changed of its own: its last verification, or its reception when none read the source.
     */
    public function settledAt(): DateTimeImmutable
    {
        return $this->verifiedAt ?? $this->receivedAt;
    }

    /**
     * @return array{id: string, source: string, target: string, status: string, due: bool, received_at: string, verified_at: ?string, kind: string, author: ?array{name: string, url: ?string}, content: string, published: ?string, reply_to: ?string, comment: ?array{thread: string, comment: string}}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'source' => $this->source->toString(),
            'target' => $this->target->toString(),
            'status' => $this->status->value,
            'due' => $this->due,
            'received_at' => $this->receivedAt->format(DateTimeInterface::ATOM),
            'verified_at' => $this->verifiedAt?->format(DateTimeInterface::ATOM),
            'kind' => $this->kind->value,
            'author' => $this->author?->toArray(),
            'content' => $this->content,
            'published' => $this->published?->format(DateTimeInterface::ATOM),
            'reply_to' => $this->replyTo?->toString(),
            'comment' => $this->comment?->toArray(),
        ];
    }

    /**
     * A mention read back from `toArray()`, every value checked again. A row written before the parent and the comment
     * were kept has neither.
     *
     * @param array<array-key, mixed> $values
     *
     * @throws InvalidStoredMention when a value is missing or wrong
     */
    public static function fromArray(array $values): self
    {
        $author = $values['author'] ?? null;
        $comment = $values['comment'] ?? null;

        if (null !== $author && !\is_array($author)) {
            throw InvalidStoredMention::because('the author is not an object.');
        }

        if (null !== $comment && !\is_array($comment)) {
            throw InvalidStoredMention::because('the comment is not an object.');
        }

        return new self(
            self::checkedId(self::string($values, 'id')),
            self::url(self::string($values, 'source')),
            self::url(self::string($values, 'target')),
            MentionStatus::tryFrom(self::string($values, 'status')) ?? throw InvalidStoredMention::because('the status is unknown.'),
            \is_bool($values['due'] ?? null) ? $values['due'] : throw InvalidStoredMention::because('"due" is not a boolean.'),
            self::date(self::string($values, 'received_at')),
            null === ($values['verified_at'] ?? null) ? null : self::date(self::string($values, 'verified_at')),
            MentionKind::tryFrom(self::string($values, 'kind')) ?? throw InvalidStoredMention::because('the kind is unknown.'),
            null === $author ? null : Author::of(self::string($author, 'name'), null === ($author['url'] ?? null) ? null : self::string($author, 'url')),
            Text::line(self::string($values, 'content'), self::MAX_CONTENT),
            null === ($values['published'] ?? null) ? null : self::published(self::string($values, 'published')),
            null === ($values['reply_to'] ?? null) ? null : self::url(self::string($values, 'reply_to')),
            null === $comment ? null : CommentLink::of(self::string($comment, 'thread'), self::string($comment, 'comment')),
        );
    }

    private function with(?MentionStatus $status = null, ?bool $due = null, ?DateTimeImmutable $verifiedAt = null): self
    {
        return new self($this->id, $this->source, $this->target, $status ?? $this->status, $due ?? $this->due, $this->receivedAt, $verifiedAt ?? $this->verifiedAt, $this->kind, $this->author, $this->content, $this->published, $this->replyTo, $this->comment);
    }

    private static function checkedId(string $id): string
    {
        return 1 === preg_match('/^[0-9a-f]{32}$/D', $id) ? $id : throw InvalidStoredMention::because('the identifier is not 32 hexadecimal digits.');
    }

    /**
     * @param array<array-key, mixed> $values
     */
    private static function string(array $values, string $key): string
    {
        $value = $values[$key] ?? null;

        return \is_string($value) ? $value : throw InvalidStoredMention::because(\sprintf('"%s" is not text.', $key));
    }

    private static function url(string $url): Url
    {
        try {
            return Url::fromString($url, allowLocalhost: true);
        } catch (UrlException $urlException) {
            throw InvalidStoredMention::because('an address is not valid: '.$urlException->getMessage());
        }
    }

    private function storable(?DateTimeImmutable $published): ?DateTimeImmutable
    {
        $published = $published?->setTimezone(new DateTimeZone('UTC'));

        return 1 === preg_match('/^(?!0000)\d{4}$/', (string) $published?->format('Y')) ? $published : null;
    }

    /**
     * None for a date that cannot be read: a page chose it, and versions before 0.3 kept any.
     */
    private static function published(string $date): ?DateTimeImmutable
    {
        $read = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $date, new DateTimeZone('UTC'));

        return false === $read ? null : $read;
    }

    private static function date(string $date): DateTimeImmutable
    {
        $read = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $date, new DateTimeZone('UTC'));

        return false === $read ? throw InvalidStoredMention::because(\sprintf('"%s" is not a date.', $date)) : $read;
    }
}
