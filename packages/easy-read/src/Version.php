<?php

declare(strict_types=1);

namespace Phil\EasyRead;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * One simpler version of a content item: its level and locale, the audience it is written for, its text, the state of
 * the source it was written from, who wrote it and whether a tool helped, where it stands, the justifications its
 * author gave for what the checks still find, and the reviews of its current round.
 *
 * The disclosure names the declaration of the tool that drafted the text, as phil/creation-disclosure keeps it; null
 * when a person wrote it alone. The member who last revised the text is kept beside its author: neither reviews it. An
 * author, a reviser, a reviewer or a member who withdrew the version is null once forgotten.
 */
final readonly class Version
{
    /**
     * @param array<string, string> $justifications the reason given for each rule that still finds something
     * @param list<Review>          $reviews        the reviews since the version was last submitted
     */
    public function __construct(
        public string $id,
        public ContentRef $content,
        public Level $level,
        public string $locale,
        public Audience $audience,
        public string $text,
        public string $sourceFingerprint,
        public ?string $author,
        public ?string $disclosure,
        public Status $status,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public array $justifications = [],
        public array $reviews = [],
        public ?string $withdrawnBy = null,
        public ?string $withdrawalReason = null,
        public ?string $revisedBy = null,
    ) {
    }

    /**
     * Whether a tool drafted the text, as its disclosure declares.
     */
    public function isAssisted(): bool
    {
        return null !== $this->disclosure;
    }

    /**
     * Whether the version was written from that state of the source. A validated version written from an older state
     * is stale: the source changed since.
     */
    public function isWrittenFrom(string $sourceFingerprint): bool
    {
        return $sourceFingerprint === $this->sourceFingerprint;
    }

    /**
     * Whether the version may carry the easy-to-read logo: an easy-read version validated by readers it is written for,
     * as the rules of Inclusion Europe require. A plain-language version never carries it.
     */
    public function mayCarryEasyReadLogo(): bool
    {
        return Level::EasyRead === $this->level && Status::Validated === $this->status && $this->approvals(ReviewerRole::Panel) > 0;
    }

    /**
     * The approvals of the current round given in that role.
     */
    public function approvals(ReviewerRole $role): int
    {
        return \count(array_filter($this->reviews, static fn (Review $review): bool => $review->approved && $role === $review->role));
    }

    /**
     * The version with these fields changed, the rest kept.
     *
     * @param array<string, string>|null $justifications
     * @param list<Review>|null          $reviews
     */
    public function with(
        Status $status,
        DateTimeImmutable $at,
        ?string $text = null,
        ?string $disclosure = null,
        ?array $justifications = null,
        ?array $reviews = null,
        ?string $withdrawnBy = null,
        ?string $withdrawalReason = null,
        ?string $revisedBy = null,
    ): self {
        return new self(
            $this->id,
            $this->content,
            $this->level,
            $this->locale,
            $this->audience,
            $text ?? $this->text,
            $this->sourceFingerprint,
            $this->author,
            null === $text ? $this->disclosure : $disclosure,
            $status,
            $this->createdAt,
            $at,
            $justifications ?? $this->justifications,
            $reviews ?? $this->reviews,
            $withdrawnBy ?? $this->withdrawnBy,
            $withdrawalReason ?? $this->withdrawalReason,
            $revisedBy ?? $this->revisedBy,
        );
    }

    /**
     * The version without the member's name, as author, reviser, reviewer or the one who withdrew it: the version, its reviews
     * and its dates stay.
     */
    public function withoutMember(string $member): self
    {
        return new self(
            $this->id,
            $this->content,
            $this->level,
            $this->locale,
            $this->audience,
            $this->text,
            $this->sourceFingerprint,
            $member === $this->author ? null : $this->author,
            $this->disclosure,
            $this->status,
            $this->createdAt,
            $this->updatedAt,
            $this->justifications,
            array_map(static fn (Review $review): Review => $member === $review->reviewer ? $review->withoutReviewer() : $review, $this->reviews),
            $member === $this->withdrawnBy ? null : $this->withdrawnBy,
            $this->withdrawalReason,
            $member === $this->revisedBy ? null : $this->revisedBy,
        );
    }

    /**
     * Whether the member wrote the text: its author or the member who last revised it.
     */
    public function isWrittenBy(string $member): bool
    {
        return $member === $this->author || $member === $this->revisedBy;
    }

    /**
     * Whether the member wrote or revised the version, reviewed it in its current round or withdrew it.
     */
    public function involves(string $member): bool
    {
        if ($this->isWrittenBy($member) || $member === $this->withdrawnBy) {
            return true;
        }

        return array_any($this->reviews, static fn (Review $review): bool => $member === $review->reviewer);
    }

    /**
     * The version as plain values, for an export or an API: dates in ISO 8601.
     *
     * @return array{id: string, content: string, level: string, locale: string, audience: array{description: string, barriers: list<string>}, text: string, source_fingerprint: string, author: ?string, disclosure: ?string, status: string, created_at: string, updated_at: string, justifications: array<string, string>, reviews: list<array{reviewer: ?string, role: string, approved: bool, comment: ?string, at: string}>, withdrawn_by: ?string, withdrawal_reason: ?string, revised_by: ?string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'content' => $this->content->key(),
            'level' => $this->level->value,
            'locale' => $this->locale,
            'audience' => $this->audience->toArray(),
            'text' => $this->text,
            'source_fingerprint' => $this->sourceFingerprint,
            'author' => $this->author,
            'disclosure' => $this->disclosure,
            'status' => $this->status->value,
            'created_at' => $this->createdAt->format(DateTimeInterface::ATOM),
            'updated_at' => $this->updatedAt->format(DateTimeInterface::ATOM),
            'justifications' => $this->justifications,
            'reviews' => array_map(static fn (Review $review): array => $review->toArray(), $this->reviews),
            'withdrawn_by' => $this->withdrawnBy,
            'withdrawal_reason' => $this->withdrawalReason,
            'revised_by' => $this->revisedBy,
        ];
    }
}
