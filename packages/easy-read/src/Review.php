<?php

declare(strict_types=1);

namespace Phil\EasyRead;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * One review of a version: who gave it, for whom they speak, whether they approve, what they say, and when. A reviewer
 * is null once forgotten; the review stays.
 */
final readonly class Review
{
    public function __construct(
        public ?string $reviewer,
        public ReviewerRole $role,
        public bool $approved,
        public ?string $comment,
        public DateTimeImmutable $at,
    ) {
    }

    /**
     * The review without its reviewer's name.
     */
    public function withoutReviewer(): self
    {
        return new self(null, $this->role, $this->approved, $this->comment, $this->at);
    }

    /**
     * @return array{reviewer: ?string, role: string, approved: bool, comment: ?string, at: string}
     */
    public function toArray(): array
    {
        return [
            'reviewer' => $this->reviewer,
            'role' => $this->role->value,
            'approved' => $this->approved,
            'comment' => $this->comment,
            'at' => $this->at->format(DateTimeInterface::ATOM),
        ];
    }
}
