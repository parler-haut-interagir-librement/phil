<?php

declare(strict_types=1);

namespace Phil\PageProtection;

use DateTimeImmutable;

/**
 * One line of the protection journal: what happened to the protection of a page and a gesture, when, by whom and why.
 * A protection that reaches its end has no actor; its reason is the one it held.
 */
final readonly class JournalEntry
{
    public function __construct(
        public string $subject,
        public Gesture $gesture,
        public JournalAction $action,
        public DateTimeImmutable $at,
        public string $reason,
        public ?string $actor = null,
        public ?string $level = null,
        public ?DateTimeImmutable $until = null,
        public bool $cascade = false,
    ) {
    }

    /**
     * The same line, kept for another member: the erasure of a person keeps the journal.
     */
    public function withActor(string $member): self
    {
        return new self($this->subject, $this->gesture, $this->action, $this->at, $this->reason, $member, $this->level, $this->until, $this->cascade);
    }
}
