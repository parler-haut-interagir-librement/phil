<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Record;

use DateTimeImmutable;
use Phil\ContentBundle\Application\Publication\Publication;

/**
 * What is kept of a content in one language: who answers for it, what they verified, and its two dates. Each language
 * has its own record, so a translation never inherits the verification of another. Instants are in UTC.
 */
final readonly class ExpiryRecord
{
    /**
     * @param DateTimeImmutable|null $trackedAt       since when it is followed under the rule of its kind; `null` before its
     *                                                first publication
     * @param int                    $revision        0 before the record is first saved
     * @param string|null            $reviewer        a stable identifier, never an email address
     * @param int|null               $reviewEveryDays in place of the rule of the kind
     * @param int|null               $verifiedVersion the version online when it was verified
     * @param DateTimeImmutable|null $visibleFrom     the end of the embargo
     * @param DateTimeImmutable|null $expiresAt       the first instant the content is expired
     * @param DateTimeImmutable|null $expiredAt       when the action was applied
     * @param string|null            $blockedReason   why the action could not be applied, since its date
     */
    public function __construct(
        public Publication $publication,
        public ?DateTimeImmutable $trackedAt = null,
        public int $revision = 0,
        public ?string $reviewer = null,
        public ?int $reviewEveryDays = null,
        public ?DateTimeImmutable $verifiedAt = null,
        public ?string $verifiedBy = null,
        public ?int $verifiedVersion = null,
        public ?DateTimeImmutable $remindAt = null,
        public ?DateTimeImmutable $nextReviewAt = null,
        public ReminderStage $reminded = ReminderStage::None,
        public ?DateTimeImmutable $visibleFrom = null,
        public ?DateTimeImmutable $expiresAt = null,
        public ?string $action = null,
        public ?string $target = null,
        public ?DateTimeImmutable $expiredAt = null,
        public ?DateTimeImmutable $closedAt = null,
        public ?ClosureReason $closure = null,
        public ?string $blockedReason = null,
    ) {
    }

    public function isClosed(): bool
    {
        return $this->closedAt instanceof DateTimeImmutable;
    }

    /**
     * Whether its date has come and its action is still to be applied.
     */
    public function isExpiryDue(DateTimeImmutable $now): bool
    {
        return !$this->isClosed() && null !== $this->action && !$this->expiredAt instanceof DateTimeImmutable && $this->expiresAt instanceof DateTimeImmutable && $this->expiresAt <= $now;
    }

    public function saved(): self
    {
        return clone($this, ['revision' => $this->revision + 1]);
    }

    public function trackedFrom(DateTimeImmutable $at): self
    {
        return clone($this, ['trackedAt' => $at]);
    }

    public function reviewedBy(?string $reviewer, ?int $everyDays): self
    {
        return clone($this, ['reviewer' => $reviewer, 'reviewEveryDays' => $everyDays]);
    }

    public function verified(DateTimeImmutable $at, string $by, int $version): self
    {
        return clone($this, ['verifiedAt' => $at, 'verifiedBy' => $by, 'verifiedVersion' => $version]);
    }

    /**
     * The end of the current verification, whose reminders start over; `null` when none is asked.
     */
    public function dueForReview(?DateTimeImmutable $remindAt, ?DateTimeImmutable $nextReviewAt): self
    {
        return clone($this, ['remindAt' => $remindAt, 'nextReviewAt' => $nextReviewAt, 'reminded' => ReminderStage::None]);
    }

    public function remindedOf(ReminderStage $stage): self
    {
        return clone($this, ['reminded' => $stage]);
    }

    public function embargoedUntil(?DateTimeImmutable $visibleFrom): self
    {
        return clone($this, ['visibleFrom' => $visibleFrom]);
    }

    public function expiring(?DateTimeImmutable $expiresAt, ?string $action, ?string $target): self
    {
        return clone($this, ['expiresAt' => $expiresAt, 'action' => $action, 'target' => $target, 'expiredAt' => null, 'blockedReason' => null]);
    }

    public function expired(DateTimeImmutable $at): self
    {
        return clone($this, ['expiredAt' => $at, 'blockedReason' => null]);
    }

    public function blocked(string $reason): self
    {
        return clone($this, ['blockedReason' => $reason]);
    }

    /**
     * The record of a content that is back, from the trash: its dates still hold.
     */
    public function reopened(): self
    {
        return clone($this, ['closedAt' => null, 'closure' => null]);
    }

    public function closed(DateTimeImmutable $at, ClosureReason $reason): self
    {
        return clone($this, ['closedAt' => $at, 'closure' => $reason]);
    }

    public function withoutPerson(string $actor): self
    {
        return clone($this, [
            'reviewer' => $actor === $this->reviewer ? null : $this->reviewer,
            'verifiedBy' => $actor === $this->verifiedBy ? null : $this->verifiedBy,
        ]);
    }
}
