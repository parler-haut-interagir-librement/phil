<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits;

use DateTimeImmutable;
use Phil\TextDiff\Tokenizer;

/**
 * One suggested edit: the text its author saw, the text they propose, how both are cut into tokens to compare them, and
 * the mandatory summary. Its status changes once, from pending to accepted, partly accepted, rejected or withdrawn.
 *
 * The author is null once the member was erased from an accepted suggestion; the reviewer is null while it waits, after
 * a withdrawal, and once the member who reviewed it was erased.
 */
final readonly class Suggestion
{
    public function __construct(
        public string $id,
        public Target $target,
        public ?string $author,
        public string $base,
        public string $proposed,
        public Tokenizer $tokenizer,
        public string $summary,
        public DateTimeImmutable $submittedAt,
        public SuggestionStatus $status = SuggestionStatus::Pending,
        public ?string $reviewer = null,
        public ?DateTimeImmutable $decidedAt = null,
        public ?string $reason = null,
    ) {
    }

    public function isPending(): bool
    {
        return $this->status->isPending();
    }

    /**
     * The suggestion decided: accepted whole or in part, or rejected with a reason, by this reviewer at this instant.
     */
    public function decided(SuggestionStatus $status, string $reviewer, DateTimeImmutable $at, ?string $reason = null): self
    {
        return new self($this->id, $this->target, $this->author, $this->base, $this->proposed, $this->tokenizer, $this->summary, $this->submittedAt, $status, $reviewer, $at, $reason);
    }

    /**
     * The suggestion withdrawn by its author at this instant.
     */
    public function withdrawn(DateTimeImmutable $at): self
    {
        return new self($this->id, $this->target, $this->author, $this->base, $this->proposed, $this->tokenizer, $this->summary, $this->submittedAt, SuggestionStatus::Withdrawn, null, $at);
    }

    /**
     * The suggestion without the name of this member, as author or as reviewer.
     */
    public function without(string $member): self
    {
        return new self(
            $this->id,
            $this->target,
            $member === $this->author ? null : $this->author,
            $this->base,
            $this->proposed,
            $this->tokenizer,
            $this->summary,
            $this->submittedAt,
            $this->status,
            $member === $this->reviewer ? null : $this->reviewer,
            $this->decidedAt,
            $this->reason,
        );
    }
}
