<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Override;
use Phil\MembershipBundle\Domain\Contract\MembershipRepository;
use Phil\MembershipBundle\Domain\Membership\Source;
use Phil\MembershipBundle\Domain\Membership\SourceKind;
use Phil\MembershipBundle\Domain\Model\AttachedMember;
use Phil\MembershipBundle\Domain\Model\Membership;
use Phil\MembershipBundle\Domain\Model\MembershipUse;

/**
 * `MembershipRepository` on the Doctrine ORM, over `phil_membership`, `phil_membership_attached` and
 * `phil_membership_use`.
 *
 * Good standing is read in SQL with the same rule as `Membership::statusAt()`: started, not cancelled, and within its
 * end or grace period, or never ending.
 */
final readonly class DoctrineMembershipRepository implements MembershipRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function find(string $id): ?Membership
    {
        return $this->entityManager->find(Membership::class, $id);
    }

    #[Override]
    public function findByCard(string $cardCode): ?Membership
    {
        return $this->entityManager->getRepository(Membership::class)->findOneBy(['cardCode' => $cardCode]);
    }

    #[Override]
    public function fromSource(Source $source): array
    {
        $query = $this->memberships()
            ->where('membership.sourceKind = :kind')
            ->setParameter('kind', $source->kind->value);

        if (null === $source->reference) {
            $query->andWhere('membership.sourceReference IS NULL');
        } else {
            $query->andWhere('membership.sourceReference = :reference AND LENGTH(membership.sourceReference) = LENGTH(:reference)')->setParameter('reference', $source->reference);
        }

        /** @var list<Membership> */
        return $query->orderBy('membership.memberSince', 'ASC')->addOrderBy('membership.id', 'ASC')->getQuery()->getResult();
    }

    #[Override]
    public function heldBy(string $member): array
    {
        /** @var list<Membership> */
        return $this->memberships()
            ->where('membership.member = :member AND LENGTH(membership.member) = LENGTH(:member)')
            ->setParameter('member', $member)
            ->orderBy('membership.memberSince', 'ASC')
            ->addOrderBy('membership.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function attaching(string $member): array
    {
        /** @var list<Membership> */
        return $this->memberships()
            ->innerJoin(AttachedMember::class, 'attached', 'WITH', 'attached.membershipId = membership.id')
            ->where('attached.member = :member AND LENGTH(attached.member) = LENGTH(:member)')
            ->setParameter('member', $member)
            ->orderBy('membership.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function inGoodStandingAt(DateTimeImmutable $at, int $limit, int $offset = 0): array
    {
        $members = array_unique([...$this->standingHolders($at), ...$this->standingAttached($at)]);
        sort($members, \SORT_STRING);

        return \array_slice($members, $offset, $limit);
    }

    #[Override]
    public function countInGoodStandingAt(DateTimeImmutable $at): int
    {
        return \count(array_unique([...$this->standingHolders($at), ...$this->standingAttached($at)]));
    }

    #[Override]
    public function awaitingReminder(DateTimeImmutable $from, DateTimeImmutable $until, int $limit): array
    {
        /** @var list<Membership> */
        return $this->memberships()
            ->where('membership.endsAt >= :from AND membership.endsAt < :until')
            ->andWhere('membership.cancelledAt IS NULL')
            ->andWhere('membership.sourceKind <> :subscription')
            ->andWhere('membership.remindedFor IS NULL OR membership.remindedFor <> membership.endsAt')
            ->setParameter('from', $from, 'datetime_utc_immutable')
            ->setParameter('until', $until, 'datetime_utc_immutable')
            ->setParameter('subscription', SourceKind::Subscription->value)
            ->orderBy('membership.endsAt', 'ASC')
            ->addOrderBy('membership.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function add(Membership $membership): void
    {
        $this->entityManager->persist($membership);
    }

    #[Override]
    public function attachedTo(string $membershipId): array
    {
        /** @var list<AttachedMember> */
        return $this->entityManager->getRepository(AttachedMember::class)->findBy(['membershipId' => $membershipId], ['attachedAt' => 'ASC', 'member' => 'ASC']);
    }

    #[Override]
    public function attach(AttachedMember $attached): void
    {
        $this->entityManager->persist($attached);
    }

    #[Override]
    public function detach(AttachedMember $attached): void
    {
        $this->entityManager->remove($attached);
    }

    #[Override]
    public function usesOf(string $membershipId): array
    {
        /** @var list<MembershipUse> */
        return $this->entityManager->getRepository(MembershipUse::class)->findBy(['membershipId' => $membershipId], ['usedAt' => 'ASC', 'usage' => 'ASC']);
    }

    #[Override]
    public function addUse(MembershipUse $use): void
    {
        $this->entityManager->persist($use);
    }

    #[Override]
    public function removeUse(MembershipUse $use): void
    {
        $this->entityManager->remove($use);
    }

    private function memberships(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('membership')->from(Membership::class, 'membership');
    }

    /**
     * @return list<string>
     */
    private function standingHolders(DateTimeImmutable $at): array
    {
        /** @var list<array{member: string}> $rows */
        $rows = $this->standing($at)->select('DISTINCT membership.member AS member, LENGTH(membership.member) AS length')->getQuery()->getScalarResult();

        return array_column($rows, 'member');
    }

    /**
     * @return list<string>
     */
    private function standingAttached(DateTimeImmutable $at): array
    {
        /** @var list<array{member: string}> $rows */
        $rows = $this->standing($at)
            ->select('DISTINCT attached.member AS member, LENGTH(attached.member) AS length')
            ->innerJoin(AttachedMember::class, 'attached', 'WITH', 'attached.membershipId = membership.id')
            ->getQuery()
            ->getScalarResult();

        return array_column($rows, 'member');
    }

    private function standing(DateTimeImmutable $at): QueryBuilder
    {
        return $this->memberships()
            ->where('membership.continuousSince <= :at')
            ->andWhere('membership.cancelledAt IS NULL OR membership.cancelledAt > :at')
            // The grace period ends with or after the membership, and is null only for one that never ends.
            ->andWhere('membership.graceEndsAt IS NULL OR membership.graceEndsAt > :at')
            ->setParameter('at', $at, 'datetime_utc_immutable');
    }
}
