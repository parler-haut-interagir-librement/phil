<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Tests\Unit\Support;

use DateTimeImmutable;
use Override;
use Phil\MembershipBundle\Domain\Contract\MembershipRepository;
use Phil\MembershipBundle\Domain\Membership\Source;
use Phil\MembershipBundle\Domain\Membership\SourceKind;
use Phil\MembershipBundle\Domain\Model\AttachedMember;
use Phil\MembershipBundle\Domain\Model\Membership;
use Phil\MembershipBundle\Domain\Model\MembershipUse;

/**
 * The memberships in arrays, with the rules of the Doctrine repository.
 */
final class InMemoryMemberships implements MembershipRepository
{
    /** @var array<string, Membership> */
    private array $memberships = [];

    /** @var list<AttachedMember> */
    private array $attached = [];

    /** @var list<MembershipUse> */
    private array $uses = [];

    #[Override]
    public function find(string $id): ?Membership
    {
        return $this->memberships[$id] ?? null;
    }

    #[Override]
    public function findByCard(string $cardCode): ?Membership
    {
        foreach ($this->memberships as $membership) {
            if ($membership->cardCode === $cardCode) {
                return $membership;
            }
        }

        return null;
    }

    #[Override]
    public function fromSource(Source $source): array
    {
        return array_values(array_filter($this->memberships, static fn (Membership $membership): bool => $membership->source()->equals($source)));
    }

    #[Override]
    public function heldBy(string $member): array
    {
        return array_values(array_filter($this->memberships, static fn (Membership $membership): bool => $membership->member === $member));
    }

    #[Override]
    public function attaching(string $member): array
    {
        $memberships = [];

        foreach ($this->attached as $attached) {
            if ($attached->member === $member) {
                $memberships[] = $this->memberships[$attached->membershipId];
            }
        }

        return $memberships;
    }

    #[Override]
    public function inGoodStandingAt(DateTimeImmutable $at, int $limit, int $offset = 0): array
    {
        $members = $this->standing($at);

        return \array_slice($members, $offset, $limit);
    }

    #[Override]
    public function countInGoodStandingAt(DateTimeImmutable $at): int
    {
        return \count($this->standing($at));
    }

    #[Override]
    public function awaitingReminder(DateTimeImmutable $from, DateTimeImmutable $until, int $limit): array
    {
        $due = array_filter($this->memberships, static function (Membership $membership) use ($from, $until): bool {
            $end = $membership->endsAt();

            return $end instanceof DateTimeImmutable && $end >= $from && $end < $until && !$membership->cancelledAt() instanceof DateTimeImmutable
                && SourceKind::Subscription !== $membership->sourceKind && !$membership->remindedForCurrentEnd();
        });
        usort($due, static fn (Membership $a, Membership $b): int => [$a->endsAt(), $a->id] <=> [$b->endsAt(), $b->id]);

        return \array_slice($due, 0, $limit);
    }

    #[Override]
    public function add(Membership $membership): void
    {
        $this->memberships[$membership->id] = $membership;
    }

    #[Override]
    public function attachedTo(string $membershipId): array
    {
        return array_values(array_filter($this->attached, static fn (AttachedMember $attached): bool => $attached->membershipId === $membershipId));
    }

    #[Override]
    public function attach(AttachedMember $attached): void
    {
        $this->attached[] = $attached;
    }

    #[Override]
    public function detach(AttachedMember $attached): void
    {
        $this->attached = array_values(array_filter($this->attached, static fn (AttachedMember $other): bool => $other !== $attached));
    }

    #[Override]
    public function usesOf(string $membershipId): array
    {
        return array_values(array_filter($this->uses, static fn (MembershipUse $use): bool => $use->membershipId === $membershipId));
    }

    #[Override]
    public function addUse(MembershipUse $use): void
    {
        $this->uses[] = $use;
    }

    #[Override]
    public function removeUse(MembershipUse $use): void
    {
        $this->uses = array_values(array_filter($this->uses, static fn (MembershipUse $other): bool => $other !== $use));
    }

    /**
     * @return list<string>
     */
    private function standing(DateTimeImmutable $at): array
    {
        $members = [];

        foreach ($this->memberships as $membership) {
            if ($membership->inGoodStandingAt($at)) {
                $members[] = $membership->member;

                foreach ($this->attachedTo($membership->id) as $attached) {
                    $members[] = $attached->member;
                }
            }
        }

        $members = array_values(array_unique($members));
        sort($members, \SORT_STRING);

        return $members;
    }
}
