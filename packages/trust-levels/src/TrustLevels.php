<?php

declare(strict_types=1);

namespace Phil\TrustLevels;

use DateTimeImmutable;
use Phil\TrustLevels\Contract\TrustStoreInterface;
use Phil\TrustLevels\Event\TrustLevelChanged;
use Phil\TrustLevels\Exception\PrivilegeMissing;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The members' levels: what they allow, and how activity and hands change them.
 *
 * The activity climbs a member up the ladder, one level after the other in the same evaluation. A level no longer kept
 * by the activity is kept for its grace, then lost down to the highest level the activity keeps; the grace starts
 * again from zero when the activity keeps the level again. A grant is a floor, a restriction a ceiling, until released.
 *
 * The service holds no state between calls: one instance serves every request of a worker. Two evaluations of the same
 * member at once write the last one; the application serializes them, with a lock per member, where that matters.
 */
final readonly class TrustLevels
{
    public function __construct(
        private TrustLadder $ladder,
        private TrustStoreInterface $store,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    public function ladder(): TrustLadder
    {
        return $this->ladder;
    }

    /**
     * Where the member stands. A member never stored, or stored at a level the ladder no longer has, stands at the entry
     * level, without a pin.
     */
    public function stateOf(string $member): TrustState
    {
        $member = Identifier::member($member);
        $state = $this->store->find($member);

        if (!$state instanceof TrustState) {
            return new TrustState($member, $this->ladder->entry()->name, $this->clock->now());
        }

        if (!$this->ladder->has($state->level)) {
            return new TrustState($member, $this->ladder->entry()->name, $state->since);
        }

        if ($state->pin instanceof Pin && !$this->ladder->has($state->pin->level)) {
            return new TrustState($member, $state->level, $state->since, $state->failingSince);
        }

        return $state;
    }

    public function levelOf(string $member): string
    {
        return $this->stateOf($member)->level;
    }

    /**
     * Whether the member's level opens the privilege. A privilege the ladder does not name is allowed to nobody.
     */
    public function allows(string $member, string $privilege): bool
    {
        return $this->ladder->allows($this->levelOf($member), $privilege);
    }

    /**
     * @throws PrivilegeMissing when the member's level does not open the privilege
     */
    public function require(string $member, string $privilege): void
    {
        if (!$this->allows($member, $privilege)) {
            throw PrivilegeMissing::for($privilege, $this->ladder->minimumFor($privilege) ?? 'none');
        }
    }

    /**
     * Whether a member who joined then is still shown as new, so that others are patient with a first contribution.
     */
    public function isNewcomer(DateTimeImmutable $joinedAt): bool
    {
        return $joinedAt->add($this->ladder->newcomerPeriod) > $this->clock->now();
    }

    /**
     * Decides the member's level from the activity, saves it, and gives the change when the level moved.
     */
    public function evaluate(string $member, Activity $activity): ?TrustChange
    {
        return $this->decide($this->stateOf($member), $activity, null, null);
    }

    /**
     * Grants a level by hand: the member stands at least there, whatever the activity, until released.
     */
    public function grant(string $member, string $level, string $by, string $reason): ?TrustChange
    {
        return $this->pin($member, PinKind::Granted, $level, $by, $reason);
    }

    /**
     * Restricts the member by hand: the member stands at most there, whatever the activity, until released.
     */
    public function restrict(string $member, string $level, string $by, string $reason): ?TrustChange
    {
        return $this->pin($member, PinKind::Restricted, $level, $by, $reason);
    }

    /**
     * Lifts the pin and lets the activity decide again, at once.
     */
    public function release(string $member, string $reason, Activity $activity): ?TrustChange
    {
        $state = $this->stateOf($member);
        $unpinned = new TrustState($state->member, $state->level, $state->since, $state->failingSince);

        return $this->decide($unpinned, $activity, ChangeReason::Released, Identifier::reason($reason), $state->pin instanceof Pin);
    }

    private function pin(string $member, PinKind $kind, string $level, string $by, string $reason): ?TrustChange
    {
        $this->ladder->level($level);
        $state = $this->stateOf($member);
        $now = $this->clock->now();
        $pin = new Pin($kind, $level, $by, $reason, $now);
        $holds = PinKind::Granted === $kind
            ? $this->ladder->isAtLeast($state->level, $level)
            : $this->ladder->isAtLeast($level, $state->level);
        $to = $holds ? $state->level : $level;
        $reasonOfChange = PinKind::Granted === $kind ? ChangeReason::Granted : ChangeReason::Restricted;

        return $this->apply($state, $to, $holds ? $state->failingSince : null, $pin, $reasonOfChange, $pin->reason, $now, true);
    }

    private function decide(TrustState $state, Activity $activity, ?ChangeReason $reason, ?string $note, bool $mustSave = false): ?TrustChange
    {
        $now = $this->clock->now();
        $pin = $state->pin;
        $floor = PinKind::Granted === $pin?->kind ? $pin->level : null;
        $ceiling = PinKind::Restricted === $pin?->kind ? $pin->level : null;
        $level = $state->level;
        $failingSince = $state->failingSince;

        while (($next = $this->ladder->above($level)) instanceof Level
            && !$next->manual
            && (null === $ceiling || $this->ladder->isAtLeast($ceiling, $next->name))
            && $next->isReachedBy($activity, $now)) {
            $level = $next->name;
        }

        $current = $this->ladder->level($level);

        if ($level !== $state->level || $this->isHeld($current, $floor, $activity, $now)) {
            $failingSince = null;
        } elseif ($current->manual) {
            $level = $this->fallFrom($level, $floor, $activity, $now);
            $failingSince = null;
        } else {
            $failingSince ??= $now;

            if ($failingSince->add($this->ladder->graceOf($current)) <= $now) {
                $level = $this->fallFrom($level, $floor, $activity, $now);
                $failingSince = null;
            }
        }

        $upward = $this->ladder->isAtLeast($level, $state->level);
        $changed = $failingSince?->getTimestamp() !== $state->failingSince?->getTimestamp();

        return $this->apply($state, $level, $failingSince, $pin, $reason ?? ($upward ? ChangeReason::Promoted : ChangeReason::Demoted), $note, $now, $mustSave || $changed);
    }

    /**
     * Whether the member keeps the level without counting on the grace: the entry level, a level at or under the floor,
     * or an automatic level the activity keeps.
     */
    private function isHeld(Level $level, ?string $floor, Activity $activity, DateTimeImmutable $now): bool
    {
        return $level === $this->ladder->entry()
            || (null !== $floor && $this->ladder->isAtLeast($floor, $level->name))
            || (!$level->manual && $level->isKeptBy($activity, $now));
    }

    /**
     * The highest level under the given one that the member keeps.
     */
    private function fallFrom(string $level, ?string $floor, Activity $activity, DateTimeImmutable $now): string
    {
        $below = $this->ladder->below($level) ?? $this->ladder->entry();

        while (!$this->isHeld($below, $floor, $activity, $now)) {
            $below = $this->ladder->below($below->name) ?? $this->ladder->entry();
        }

        return $below->name;
    }

    private function apply(TrustState $state, string $to, ?DateTimeImmutable $failingSince, ?Pin $pin, ChangeReason $reason, ?string $note, DateTimeImmutable $now, bool $mustSave): ?TrustChange
    {
        if ($to === $state->level) {
            if ($mustSave) {
                $this->store->save(new TrustState($state->member, $to, $state->since, $failingSince, $pin));
            }

            return null;
        }

        $this->store->save(new TrustState($state->member, $to, $now, $failingSince, $pin));
        $before = $this->ladder->privilegesAt($state->level);
        $after = $this->ladder->privilegesAt($to);
        $change = new TrustChange(
            $state->member,
            $state->level,
            $to,
            $this->ladder->isAtLeast($to, $state->level),
            $reason,
            array_values(array_diff($after, $before)),
            array_values(array_diff($before, $after)),
            $now,
            $note,
        );
        $this->events?->dispatch(new TrustLevelChanged($change));

        return $change;
    }
}
