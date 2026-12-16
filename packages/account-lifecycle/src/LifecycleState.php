<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle;

use DateTimeImmutable;
use Phil\AccountLifecycle\Exception\InvalidAccount;

/**
 * Where an inactive account stands since its warning: the moment the warning really went out, the erasure that follows
 * from it, the reminders already handled, and the next moment the account needs a look.
 *
 * `revision` is the store's: 0 for a state never saved, then the revision it was read at; a store saves a state only
 * over that revision.
 */
final readonly class LifecycleState
{
    public function __construct(
        public string $accountId,
        public Stage $stage,
        public DateTimeImmutable $warnedAt,
        public DateTimeImmutable $eraseAt,
        public DateTimeImmutable $nextCheckAt,
        public int $remindersSent = 0,
        public bool $silent = false,
        public ?DateTimeImmutable $deactivatedAt = null,
        public int $revision = 0,
    ) {
        AccountId::check($accountId);

        if ($eraseAt <= $warnedAt) {
            throw InvalidAccount::because(\sprintf('the erasure of account "%s" falls after its warning', $accountId));
        }

        if ($nextCheckAt > $eraseAt) {
            throw InvalidAccount::because(\sprintf('account "%s" is looked at again by its erasure at the latest', $accountId));
        }

        if ($remindersSent < 0 || $remindersSent > LifecyclePolicy::MAX_REMINDERS) {
            throw InvalidAccount::because(\sprintf('account "%s" handled %d reminders; a state counts 0 to %d', $accountId, $remindersSent, LifecyclePolicy::MAX_REMINDERS));
        }

        // An erasing state keeps the deactivation of the stage it left, so that a released claim restores it.
        if (Stage::Erasing !== $stage && (Stage::Deactivated === $stage) !== $deactivatedAt instanceof DateTimeImmutable) {
            throw InvalidAccount::because(\sprintf('account "%s" has a deactivation moment exactly when it is deactivated', $accountId));
        }

        if ($revision < 0) {
            throw InvalidAccount::because(\sprintf('the revision of account "%s" is at least 0', $accountId));
        }
    }

    /**
     * The same state, as a store holds it at a revision.
     */
    public function atRevision(int $revision): self
    {
        return new self($this->accountId, $this->stage, $this->warnedAt, $this->eraseAt, $this->nextCheckAt, $this->remindersSent, $this->silent, $this->deactivatedAt, $revision);
    }

    /**
     * The same state, its erasure started.
     */
    public function erasing(): self
    {
        return new self($this->accountId, Stage::Erasing, $this->warnedAt, $this->eraseAt, $this->nextCheckAt, $this->remindersSent, $this->silent, $this->deactivatedAt, $this->revision);
    }
}
