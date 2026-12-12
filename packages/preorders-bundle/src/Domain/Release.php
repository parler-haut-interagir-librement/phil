<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain;

use DateTimeImmutable;
use Phil\PreordersBundle\Domain\Exception\InvalidPreorder;
use Phil\PreordersBundle\Domain\Exception\PreorderRefused;

/**
 * A product, an edition or a batch that comes out later and is pre-ordered until then. Its date is an estimate shown
 * to the buyers and may be postponed; its lock, at a set time or by hand, closes the pre-orders to new buyers and to
 * changes before it comes out. The lock is a soft close: its time may be moved, and a locked release reopened, until it
 * comes out. Its pre-orders are billed when it comes out.
 */
final class Release
{
    private const string KEY = '/^[a-z0-9][a-z0-9._-]{0,63}$/D';

    private function __construct(
        public readonly string $key,
        private DateTimeImmutable $expectedOn,
        private ?DateTimeImmutable $locksAt,
        private ReleaseState $state,
        private ?DateTimeImmutable $releasedAt,
    ) {
    }

    /**
     * @param string                 $key        1 to 64 lower-case letters, digits, dots, hyphens or underscores
     * @param DateTimeImmutable      $expectedOn the estimated release date shown to the buyers
     * @param DateTimeImmutable|null $locksAt    when the pre-orders close, at the latest the expected date; null keeps
     *                                           them open until the release is locked by hand or comes out
     *
     * @throws InvalidPreorder
     */
    public static function announce(string $key, DateTimeImmutable $expectedOn, ?DateTimeImmutable $locksAt = null): self
    {
        if (1 !== preg_match(self::KEY, $key)) {
            throw InvalidPreorder::because(\sprintf('"%s" is not a release key: 1 to 64 lower-case letters, digits, dots, hyphens or underscores.', $key));
        }

        if ($locksAt instanceof DateTimeImmutable && $locksAt > $expectedOn) {
            throw InvalidPreorder::because(\sprintf('The release "%s" cannot lock after its expected date.', $key));
        }

        return new self($key, $expectedOn, $locksAt, ReleaseState::Announced, null);
    }

    /**
     * Rebuilds a release as a store kept it, without checking it again.
     *
     * @internal
     */
    public static function restore(string $key, DateTimeImmutable $expectedOn, ?DateTimeImmutable $locksAt, ReleaseState $state, ?DateTimeImmutable $releasedAt): self
    {
        return new self($key, $expectedOn, $locksAt, $state, $releasedAt);
    }

    public function expectedOn(): DateTimeImmutable
    {
        return $this->expectedOn;
    }

    public function locksAt(): ?DateTimeImmutable
    {
        return $this->locksAt;
    }

    public function state(): ReleaseState
    {
        return $this->state;
    }

    public function releasedAt(): ?DateTimeImmutable
    {
        return $this->releasedAt;
    }

    /**
     * Whether the pre-orders are closed at `$at`: by hand, once out or given up, or once the lock time is reached.
     */
    public function isLockedAt(DateTimeImmutable $at): bool
    {
        if (ReleaseState::Announced !== $this->state) {
            return true;
        }

        return $this->locksAt instanceof DateTimeImmutable && $at >= $this->locksAt;
    }

    /**
     * Moves the estimated date, and the lock with it when the lock would fall after the new date.
     *
     * @throws PreorderRefused
     */
    public function postpone(DateTimeImmutable $expectedOn): void
    {
        $this->pending('be postponed');
        $this->expectedOn = $expectedOn;

        if ($this->locksAt instanceof DateTimeImmutable && $this->locksAt > $expectedOn) {
            $this->locksAt = $expectedOn;
        }
    }

    /**
     * Closes the pre-orders now, before the release comes out. Locking a locked release changes nothing.
     *
     * @throws PreorderRefused
     */
    public function lock(DateTimeImmutable $at): void
    {
        $this->pending('be locked');

        if (ReleaseState::Locked === $this->state) {
            return;
        }

        $this->state = ReleaseState::Locked;

        if (!$this->locksAt instanceof DateTimeImmutable || $this->locksAt > $at) {
            $this->locksAt = $at;
        }
    }

    /**
     * Sets, moves or clears the lock time of a release still open at `$at`: the soft close shown to the buyers.
     *
     * @param DateTimeImmutable|null $locksAt after `$at`, at the latest the expected date; null keeps the pre-orders open
     *
     * @throws InvalidPreorder
     * @throws PreorderRefused
     */
    public function scheduleLock(?DateTimeImmutable $locksAt, DateTimeImmutable $at): void
    {
        $this->pending('have its lock moved');

        if ($this->isLockedAt($at)) {
            throw PreorderRefused::locked($this->key);
        }

        $this->locksAt = $this->checkedLock($locksAt, $at);
    }

    /**
     * Undoes the lock, by hand or by time, before the release comes out: the pre-orders are taken and changed again
     * until the new lock time.
     *
     * @param DateTimeImmutable|null $locksAt after `$at`, at the latest the expected date; null keeps the pre-orders open
     *
     * @throws InvalidPreorder
     * @throws PreorderRefused
     */
    public function reopen(?DateTimeImmutable $locksAt, DateTimeImmutable $at): void
    {
        $this->pending('be reopened');

        if (!$this->isLockedAt($at)) {
            throw PreorderRefused::notLocked($this->key);
        }

        $this->locksAt = $this->checkedLock($locksAt, $at);
        $this->state = ReleaseState::Announced;
    }

    /**
     * The release is out: its pre-orders are to bill.
     *
     * @throws PreorderRefused
     */
    public function release(DateTimeImmutable $at): void
    {
        $this->pending('come out');
        $this->state = ReleaseState::Released;
        $this->releasedAt = $at;
    }

    /**
     * The release will not come out: its open pre-orders are to cancel.
     *
     * @throws PreorderRefused
     */
    public function cancel(): void
    {
        $this->pending('be given up');
        $this->state = ReleaseState::Cancelled;
    }

    private function checkedLock(?DateTimeImmutable $locksAt, DateTimeImmutable $at): ?DateTimeImmutable
    {
        if (!$locksAt instanceof DateTimeImmutable) {
            return null;
        }

        // A lock time already past would close the pre-orders at once, which is lock(), not a schedule.
        if ($locksAt <= $at) {
            throw InvalidPreorder::because(\sprintf('The release "%s" cannot lock at a time already past.', $this->key));
        }

        if ($locksAt > $this->expectedOn) {
            throw InvalidPreorder::because(\sprintf('The release "%s" cannot lock after its expected date.', $this->key));
        }

        return $locksAt;
    }

    private function pending(string $step): void
    {
        if (!$this->state->isPending()) {
            throw PreorderRefused::release($this->key, $this->state, $step);
        }
    }
}
