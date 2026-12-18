<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\MembershipBundle\Domain\Membership\Source;
use Phil\MembershipBundle\Domain\Model\AttachedMember;
use Phil\MembershipBundle\Domain\Model\Membership;
use Phil\MembershipBundle\Domain\Model\MembershipUse;

/**
 * The memberships, the members attached to them and the uses they served. Adding stages a change; the application
 * flushes its unit of work.
 */
interface MembershipRepository
{
    public function find(string $id): ?Membership;

    public function findByCard(string $cardCode): ?Membership;

    /**
     * @return list<Membership> the memberships from this source, whatever their status
     */
    public function fromSource(Source $source): array;

    /**
     * @return list<Membership> the member's own memberships, oldest first
     */
    public function heldBy(string $member): array;

    /**
     * @return list<Membership> the memberships the member is attached to
     */
    public function attaching(string $member): array;

    /**
     * The members in good standing at `$at` — holders and attached members of memberships that are new, current or in
     * their grace period —, each once, in the order of their identifiers.
     *
     * @return list<string>
     */
    public function inGoodStandingAt(DateTimeImmutable $at, int $limit, int $offset = 0): array;

    public function countInGoodStandingAt(DateTimeImmutable $at): int;

    /**
     * The memberships whose end falls in `[$from, $until)` and whose holder was not reminded of that end yet, by their
     * end: neither cancelled nor paid by a subscription, which renews itself.
     *
     * @return list<Membership>
     */
    public function awaitingReminder(DateTimeImmutable $from, DateTimeImmutable $until, int $limit): array;

    public function add(Membership $membership): void;

    /**
     * @return list<AttachedMember>
     */
    public function attachedTo(string $membershipId): array;

    public function attach(AttachedMember $attached): void;

    public function detach(AttachedMember $attached): void;

    /**
     * @return list<MembershipUse>
     */
    public function usesOf(string $membershipId): array;

    public function addUse(MembershipUse $use): void;

    public function removeUse(MembershipUse $use): void;
}
