<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements;

use DateTimeImmutable;
use Phil\ExternalEntitlements\Contract\EntitlementStore;
use Phil\ExternalEntitlements\Exception\InvalidEntitlement;

/**
 * Turns what the platforms say about their supporters into dated entitlements, kept in the store.
 *
 * A webhook may be lost, so the ledger is fed both ways: one membership at a time from webhooks, and a full rereading
 * of the source now and then, which also ends the open entitlements of members the platform no longer lists. A
 * supporter who cancels, or whose renewal fails, keeps every feature until the end of the period they paid for; a
 * supporter who changes level at a payment gets the new one from that payment and keeps the former one until the end
 * of the period it was paid for.
 * Every method takes the moment: none reads the clock.
 */
final readonly class Ledger
{
    /** @var array<string, FeatureMap> */
    private array $maps;

    /**
     * @throws InvalidEntitlement when two maps are for one source
     */
    public function __construct(
        private EntitlementStore $store,
        FeatureMap ...$maps,
    ) {
        $bySource = [];

        foreach ($maps as $map) {
            if (isset($bySource[$map->source])) {
                throw InvalidEntitlement::because(\sprintf('two feature maps are for "%s"', $map->source));
            }

            $bySource[$map->source] = $map;
        }

        $this->maps = $bySource;
    }

    /**
     * Brings the member's entitlements in line with the membership, as a webhook reports it.
     *
     * @return list<Change>
     *
     * @throws InvalidEntitlement when no feature map is for the membership's source
     */
    public function apply(Membership $membership, DateTimeImmutable $now): array
    {
        $map = $this->maps[$membership->source]
            ?? throw InvalidEntitlement::because(\sprintf('no feature map is for "%s"', $membership->source));

        $held = [];

        foreach ($this->store->forMember($membership->source, $membership->memberId) as $entitlement) {
            $held[$entitlement->feature] = $entitlement;
        }

        $changes = [];

        foreach ($this->ends($membership, $map->featuresOf($membership), $held, $now) as $feature => $end) {
            $change = $this->change($membership, $feature, $held[$feature] ?? null, $end, $now);

            if ($change instanceof Change) {
                $this->store->save($change->after);
                $changes[] = $change;
            }
        }

        return $changes;
    }

    /**
     * Rereads every member of a source. The members are all read before any is applied: a listing that fails halfway
     * ends nobody's entitlement. A member held here and missing from the listing is treated as cancelled, with no
     * end of payment known: an open entitlement ends now, a dated one runs to its end.
     *
     * @param iterable<Membership> $memberships
     *
     * @return list<Change>
     *
     * @throws InvalidEntitlement when a membership comes from another source or no feature map is for the source
     */
    public function reconcile(string $source, iterable $memberships, DateTimeImmutable $now): array
    {
        $listed = [];

        foreach ($memberships as $membership) {
            if ($membership->source !== $source) {
                throw InvalidEntitlement::because(\sprintf('a membership from "%s" is in the listing of "%s"', $membership->source, $source));
            }

            $listed[$membership->memberId] = $membership;
        }

        foreach ($this->store->members($source) as $memberId) {
            $listed[$memberId] ??= Membership::of($source, $memberId, MembershipStatus::Cancelled);
        }

        $changes = [];

        foreach ($listed as $membership) {
            $changes = [...$changes, ...$this->apply($membership, $now)];
        }

        return $changes;
    }

    public function has(string $source, string $memberId, string $feature, DateTimeImmutable $at): bool
    {
        return \in_array($feature, $this->features($source, $memberId, $at), true);
    }

    /**
     * @return list<string> the features the member holds at that moment, sorted
     */
    public function features(string $source, string $memberId, DateTimeImmutable $at): array
    {
        $features = [];

        foreach ($this->store->forMember($source, $memberId) as $entitlement) {
            if ($entitlement->isActiveAt($at)) {
                $features[] = $entitlement->feature;
            }
        }

        sort($features);

        return $features;
    }

    /**
     * The end each feature should have, null for none; a feature ends now when it should no longer hold.
     *
     * @param list<string>               $granted
     * @param array<string, Entitlement> $held
     *
     * @return array<string, ?DateTimeImmutable>
     */
    private function ends(Membership $membership, array $granted, array $held, DateTimeImmutable $now): array
    {
        $ends = [];

        foreach ($held as $feature => $entitlement) {
            if ($entitlement->isActiveAt($now)) {
                $ends[$feature] = $now;
            }
        }

        if (MembershipStatus::Active === $membership->status) {
            // A charge date already past means the platform is still charging: the next webhook or rereading settles it.
            $end = $membership->paidThrough > $now ? $membership->paidThrough : null;

            foreach ($granted as $feature) {
                $ends[$feature] = $end;
            }

            return $ends;
        }

        if (!$membership->status->hasPaid()) {
            return $ends;
        }

        foreach ([...array_keys($ends), ...$granted] as $feature) {
            $ends[$feature] = \in_array($feature, $granted, true)
                ? $this->paidPeriodEnd($membership->paidThrough, $held[$feature] ?? null, $now)
                : $this->formerLevelEnd($membership->paidThrough, $held[$feature], $now);
        }

        return $ends;
    }

    /**
     * When a lapsed or cancelled membership stops: at the end of the paid period if the platform says it, otherwise at
     * the end already held, otherwise now.
     */
    private function paidPeriodEnd(?DateTimeImmutable $paidThrough, ?Entitlement $held, DateTimeImmutable $now): DateTimeImmutable
    {
        if ($paidThrough instanceof DateTimeImmutable) {
            return max($paidThrough, $now);
        }

        return $held?->end instanceof DateTimeImmutable && $held->isActiveAt($now) ? $held->end : $now;
    }

    /**
     * When a feature the paid membership no longer grants stops: a level changed at a payment keeps the end it was
     * paid until, never pushed back by the payment of the new level; a feature held without end stops as the paid
     * period does.
     */
    private function formerLevelEnd(?DateTimeImmutable $paidThrough, Entitlement $held, DateTimeImmutable $now): DateTimeImmutable
    {
        return $held->end ?? $this->paidPeriodEnd($paidThrough, $held, $now);
    }

    private function change(Membership $membership, string $feature, ?Entitlement $before, ?DateTimeImmutable $end, DateTimeImmutable $now): ?Change
    {
        $heldNow = $before instanceof Entitlement && $before->isActiveAt($now);
        $holdsAfter = !$end instanceof DateTimeImmutable || $end > $now;

        if (!$heldNow) {
            return $holdsAfter
                ? new Change(ChangeKind::Granted, Entitlement::of($membership->source, $membership->memberId, $feature, $now, $end), $before)
                : null;
        }

        if (!$holdsAfter) {
            return new Change(ChangeKind::Ended, $before->endingAt($now), $before);
        }

        return match ($this->compareEnds($end, $before->end)) {
            0 => null,
            1 => new Change(ChangeKind::Extended, $before->endingAt($end), $before),
            default => new Change(ChangeKind::Shortened, $before->endingAt($end), $before),
        };
    }

    /**
     * Compares two ends as moments, not as objects, no end coming after every moment.
     */
    private function compareEnds(?DateTimeImmutable $end, ?DateTimeImmutable $than): int
    {
        if (!$end instanceof DateTimeImmutable || !$than instanceof DateTimeImmutable) {
            return (!$end instanceof DateTimeImmutable) <=> (!$than instanceof DateTimeImmutable);
        }

        return $end <=> $than;
    }
}
