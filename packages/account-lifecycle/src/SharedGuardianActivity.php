<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle;

use Phil\AccountLifecycle\Contract\AccountSourceInterface;
use Phil\AccountLifecycle\Contract\ExemptionRuleInterface;
use Psr\Clock\ClockInterface;

/**
 * Shares activity between a child's account and its guardians': an active guardian keeps the child, an active child
 * keeps its guardians.
 *
 * A linked account is active while it is still there and its inactivity is shorter than the policy's, or while the
 * linked-account rule exempts it — a paying parent, say. Since the exemption lasts exactly as long as the linked
 * account's activity would, the kept account is warned when the last of them goes inactive, with the full notice, as
 * if their activity were its own; a warning already sent to either side changes nothing. Only an account's own
 * activity counts, never the activity it borrows: a child does not keep its siblings through their parent, and a cycle
 * of links cannot loop.
 */
final readonly class SharedGuardianActivity implements ExemptionRuleInterface
{
    public function __construct(
        private AccountSourceInterface $accounts,
        private ClockInterface $clock,
        private LifecyclePolicy $policy = new LifecyclePolicy(),
        private ?ExemptionRuleInterface $linkedAccountRule = null,
    ) {
    }

    public function exempts(AccountSnapshot $account): bool
    {
        $now = $this->clock->now();

        foreach ([...$account->guardians, ...$account->wards] as $linkedId) {
            $linked = $this->accounts->find($linkedId);

            if (!$linked instanceof AccountSnapshot) {
                continue;
            }

            if ($linked->inactiveSince()->add($this->policy->inactivity) > $now || true === $this->linkedAccountRule?->exempts($linked)) {
                return true;
            }
        }

        return false;
    }
}
