<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle;

use DateInterval;
use DateTimeImmutable;
use Phil\AccountLifecycle\Exception\InvalidAccount;

/**
 * The decision of the lifecycle, pure: from an account, its state and the moment, what to do and what follows.
 *
 * The notice counts from the warning that really went out, never from the moment it was due. Missed reminders are
 * skipped for the closest one. Activity after the warning, the end of a relation after it, or an exemption reactivates
 * the account, even past the erasure date, as long as the erasure has not started. An account no notice can reach goes
 * its way silently, unless a relation ended or the policy warns unverified contacts. One action per decision: the
 * erasure first, then the deactivation, then a reminder.
 */
final readonly class Lifecycle
{
    public function __construct(
        public LifecyclePolicy $policy = new LifecyclePolicy(),
    ) {
    }

    public function decide(AccountSnapshot $account, ?LifecycleState $state, bool $exempt, DateTimeImmutable $now): Decision
    {
        if (!$state instanceof LifecycleState) {
            return $exempt ? new Decision(Action::None, null, null) : $this->start($account, $now);
        }

        if ($state->accountId !== $account->id) {
            throw InvalidAccount::because(\sprintf('the state of account "%s" was given with account "%s"', $state->accountId, $account->id));
        }

        if (Stage::Erasing === $state->stage) {
            return new Decision(Action::Erase, $state, null);
        }

        if ($exempt || $account->inactiveSince() > $state->warnedAt) {
            return new Decision(Action::Reactivate, $state, null);
        }

        return $this->advance($state, $now);
    }

    /**
     * The moment the policy deactivates a warned account, null when it does not.
     */
    public function deactivateAt(LifecycleState $state): ?DateTimeImmutable
    {
        return $this->policy->deactivateBefore instanceof DateInterval ? $state->eraseAt->sub($this->policy->deactivateBefore) : null;
    }

    private function start(AccountSnapshot $account, DateTimeImmutable $now): Decision
    {
        $warnAt = $account->inactiveSince()->add($this->policy->inactivity);

        if ($now < $warnAt) {
            return new Decision(Action::None, null, $warnAt);
        }

        // The token binds the warning to its second: the state keeps no fraction a store could lose.
        $warnedAt = $now->setMicrosecond(0);
        $eraseAt = $warnedAt->add($this->policy->noticeFor($account));
        $silent = !$account->verifiedContact && !$account->relationEndedAt instanceof DateTimeImmutable && !$this->policy->warnWithoutVerifiedContact;
        $nextCheckAt = $this->nextCheck(Stage::Warned, $eraseAt, 0, $silent);

        return new Decision(Action::Warn, new LifecycleState($account->id, Stage::Warned, $warnedAt, $eraseAt, $nextCheckAt, 0, $silent), $nextCheckAt);
    }

    private function advance(LifecycleState $state, DateTimeImmutable $now): Decision
    {
        if ($now >= $state->eraseAt) {
            return new Decision(Action::Erase, $state, null);
        }

        $deactivateAt = $this->deactivateAt($state);

        if (Stage::Warned === $state->stage && $deactivateAt instanceof DateTimeImmutable && $now >= $deactivateAt) {
            $nextCheckAt = $this->nextCheck(Stage::Deactivated, $state->eraseAt, $state->remindersSent, $state->silent);

            return new Decision(Action::Deactivate, new LifecycleState($state->accountId, Stage::Deactivated, $state->warnedAt, $state->eraseAt, $nextCheckAt, $state->remindersSent, $state->silent, $now, $state->revision), $nextCheckAt);
        }

        $due = $state->silent ? null : $this->dueReminder($state, $now);

        if (null !== $due) {
            $nextCheckAt = $this->nextCheck($state->stage, $state->eraseAt, $due + 1, false);

            return new Decision(Action::Remind, new LifecycleState($state->accountId, $state->stage, $state->warnedAt, $state->eraseAt, $nextCheckAt, $due + 1, false, $state->deactivatedAt, $state->revision), $nextCheckAt, $due);
        }

        $nextCheckAt = $this->nextCheck($state->stage, $state->eraseAt, $state->remindersSent, $state->silent);

        if (0 === ($nextCheckAt <=> $state->nextCheckAt)) {
            return new Decision(Action::None, $state, $state->nextCheckAt);
        }

        // Nothing to do, but the next look moved — a policy changed since the state was saved.
        return new Decision(Action::None, new LifecycleState($state->accountId, $state->stage, $state->warnedAt, $state->eraseAt, $nextCheckAt, $state->remindersSent, $state->silent, $state->deactivatedAt, $state->revision), $nextCheckAt);
    }

    /**
     * The closest reminder due and not yet handled, null when none is.
     */
    private function dueReminder(LifecycleState $state, DateTimeImmutable $now): ?int
    {
        $due = null;

        foreach ($this->policy->reminders as $index => $reminder) {
            if ($index >= $state->remindersSent && $state->eraseAt->sub($reminder) <= $now) {
                $due = $index;
            }
        }

        return $due;
    }

    private function nextCheck(Stage $stage, DateTimeImmutable $eraseAt, int $remindersSent, bool $silent): DateTimeImmutable
    {
        $next = $eraseAt;

        if (Stage::Warned === $stage && $this->policy->deactivateBefore instanceof DateInterval) {
            $next = min($next, $eraseAt->sub($this->policy->deactivateBefore));
        }

        if (!$silent) {
            foreach (\array_slice($this->policy->reminders, $remindersSent) as $reminder) {
                $next = min($next, $eraseAt->sub($reminder));
            }
        }

        return $next;
    }
}
