<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle;

use DateInterval;
use DateTimeImmutable;
use Phil\AccountLifecycle\Exception\InvalidPolicy;

/**
 * How long an account may stay inactive, and what happens then.
 *
 * An account inactive for `inactivity` is warned; it is erased `notice` after the warning really went out — never after
 * the moment it was due, so a late run takes nothing from the notice. Up to 8 reminders go out before the erasure, the
 * farthest first; `deactivateBefore` deactivates the account that long before the erasure. After the end of a relation —
 * a subscription, a membership —, `relationNotice` gives a longer notice, and the warning goes out even without a
 * verified contact. Durations are compared as they fall from one fixed instant.
 */
final readonly class LifecyclePolicy
{
    public const int MAX_REMINDERS = 8;

    public DateInterval $inactivity;

    public DateInterval $notice;

    /** @var list<DateInterval> */
    public array $reminders;

    public ?DateInterval $deactivateBefore;

    public ?DateInterval $relationNotice;

    /**
     * @param list<DateInterval> $reminders how long before the erasure each reminder goes out, the farthest first
     */
    public function __construct(
        ?DateInterval $inactivity = null,
        ?DateInterval $notice = null,
        ?array $reminders = null,
        ?DateInterval $deactivateBefore = null,
        public EraseMode $eraseMode = EraseMode::Delete,
        ?DateInterval $relationNotice = null,
        public bool $warnWithoutVerifiedContact = false,
    ) {
        $this->inactivity = clone ($inactivity ?? new DateInterval('P2Y'));
        $this->notice = clone ($notice ?? new DateInterval('P60D'));
        $this->reminders = array_map(static fn (DateInterval $reminder): DateInterval => clone $reminder, $reminders ?? [new DateInterval('P30D'), new DateInterval('P7D')]);
        $this->deactivateBefore = $deactivateBefore instanceof DateInterval ? clone $deactivateBefore : null;
        $this->relationNotice = $relationNotice instanceof DateInterval ? clone $relationNotice : null;

        if (!Durations::isPositive($this->inactivity)) {
            throw InvalidPolicy::because('the inactivity before the warning is longer than zero');
        }

        if (!Durations::isPositive($this->notice)) {
            throw InvalidPolicy::because('the notice before the erasure is longer than zero');
        }

        if ($this->relationNotice instanceof DateInterval && Durations::compare($this->relationNotice, $this->notice) < 0) {
            throw InvalidPolicy::because('the notice after the end of a relation is at least the ordinary notice');
        }

        if (\count($this->reminders) > self::MAX_REMINDERS) {
            throw InvalidPolicy::because(\sprintf('a policy sends %d reminders at most; got %d', self::MAX_REMINDERS, \count($this->reminders)));
        }

        $previous = $this->notice;

        foreach ($this->reminders as $index => $reminder) {
            if (!Durations::isPositive($reminder)) {
                throw InvalidPolicy::because(\sprintf('reminder %d goes out before the erasure, longer than zero', $index));
            }

            if (Durations::compare($reminder, $previous) >= 0) {
                throw InvalidPolicy::because(\sprintf('reminder %d goes out after the warning and the reminders before it, closer to the erasure', $index));
            }

            $previous = $reminder;
        }

        if ($this->deactivateBefore instanceof DateInterval && (!Durations::isPositive($this->deactivateBefore) || Durations::compare($this->deactivateBefore, $this->notice) >= 0)) {
            throw InvalidPolicy::because('the deactivation falls after the warning and before the erasure');
        }
    }

    /**
     * The notice of an account: the longer one after the end of a relation, when the policy sets one.
     */
    public function noticeFor(AccountSnapshot $account): DateInterval
    {
        return $account->relationEndedAt instanceof DateTimeImmutable && $this->relationNotice instanceof DateInterval ? $this->relationNotice : $this->notice;
    }
}
