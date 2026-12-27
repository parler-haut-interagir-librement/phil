<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\GroupsBundle\Domain\Contract\GroupRepositoryInterface;
use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Enum\MembershipStatus;
use Phil\GroupsBundle\Domain\Enum\Visibility;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Domain\Model\Membership;

/**
 * The groups and memberships in Doctrine: each write is flushed before the method returns. A member is compared
 * with the length of the identifier too: `utf8mb4_bin` ignores final spaces, which PHP does not.
 */
final readonly class DoctrineGroupRepository implements GroupRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function find(string $id): ?Group
    {
        return $this->entityManager->find(Group::class, $id);
    }

    #[Override]
    public function findBySlug(string $slug): ?Group
    {
        return $this->entityManager->getRepository(Group::class)->findOneBy(['slug' => $slug]);
    }

    #[Override]
    public function save(Group $group): void
    {
        $this->entityManager->persist($group);
        $this->entityManager->flush();
    }

    #[Override]
    public function remove(Group $group): void
    {
        $this->entityManager->createQueryBuilder()
            ->delete(Membership::class, 'm')
            ->where('m.groupId = :group')
            ->setParameter('group', $group->id())
            ->getQuery()
            ->execute();
        $this->entityManager->remove($group);
        $this->entityManager->flush();
    }

    #[Override]
    public function listed(int $limit, int $offset): array
    {
        /** @var list<Group> */
        return $this->entityManager->createQueryBuilder()
            ->select('g')
            ->from(Group::class, 'g')
            ->where('g.visibility IN (:listed)')
            ->setParameter('listed', [Visibility::Public->value, Visibility::Private->value])
            ->orderBy('g.name')
            ->addOrderBy('g.id')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function membership(string $groupId, string $member): ?Membership
    {
        $membership = $this->entityManager->find(Membership::class, ['groupId' => $groupId, 'member' => $member]);

        return $membership?->member() === $member ? $membership : null;
    }

    #[Override]
    public function saveMembership(Membership $membership): void
    {
        $this->entityManager->persist($membership);
        $this->entityManager->flush();
    }

    #[Override]
    public function removeMembership(Membership $membership): void
    {
        $this->entityManager->remove($membership);
        $this->entityManager->flush();
    }

    #[Override]
    public function members(string $groupId, int $limit, int $offset): array
    {
        /** @var list<Membership> */
        return $this->entityManager->createQueryBuilder()
            ->select('m')
            ->addSelect('CASE WHEN m.role = :organizer THEN 0 WHEN m.role = :co THEN 1 ELSE 2 END AS HIDDEN rank')
            ->from(Membership::class, 'm')
            ->where('m.groupId = :group')
            ->andWhere('m.status = :active')
            ->setParameter('group', $groupId)
            ->setParameter('active', MembershipStatus::Active->value)
            ->setParameter('organizer', GroupRole::Organizer->value)
            ->setParameter('co', GroupRole::CoOrganizer->value)
            ->orderBy('rank')
            ->addOrderBy('m.changedAt')
            ->addOrderBy('m.member')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function requests(string $groupId, int $limit, int $offset): array
    {
        /** @var list<Membership> */
        return $this->entityManager->createQueryBuilder()
            ->select('m')
            ->from(Membership::class, 'm')
            ->where('m.groupId = :group')
            ->andWhere('m.status = :requested')
            ->setParameter('group', $groupId)
            ->setParameter('requested', MembershipStatus::Requested->value)
            ->orderBy('m.changedAt')
            ->addOrderBy('m.member')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function countMembers(string $groupId): int
    {
        return $this->count($groupId, null);
    }

    #[Override]
    public function countOrganizers(string $groupId): int
    {
        return $this->count($groupId, GroupRole::Organizer);
    }

    #[Override]
    public function membershipsOf(string $member, int $limit, ?string $after = null): array
    {
        /** @var list<Membership> */
        return $this->entityManager->createQueryBuilder()
            ->select('m')
            ->from(Membership::class, 'm')
            ->where('m.member = :member AND LENGTH(m.member) = LENGTH(:member)')
            ->andWhere('m.groupId > :after')
            ->setParameter('member', $member)
            ->setParameter('after', $after ?? '')
            ->orderBy('m.groupId')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    private function count(string $groupId, ?GroupRole $role): int
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('COUNT(m.member)')
            ->from(Membership::class, 'm')
            ->where('m.groupId = :group')
            ->andWhere('m.status = :active')
            ->setParameter('group', $groupId)
            ->setParameter('active', MembershipStatus::Active->value);

        if ($role instanceof GroupRole) {
            $query->andWhere('m.role = :role')->setParameter('role', $role->value);
        }

        return (int) $query->getQuery()->getSingleScalarResult();
    }

    #[Override]
    public function replaceMember(string $member, string $replacement): int
    {
        return $this->entityManager->wrapInTransaction(function () use ($member, $replacement): int {
            $changed = $this->replace(Group::class, 'createdBy', $member, $replacement) + $this->replace(Membership::class, 'invitedBy', $member, $replacement);
            $this->entityManager->clear();

            return $changed;
        });
    }

    /**
     * @param class-string $class
     */
    private function replace(string $class, string $property, string $member, string $replacement): int
    {
        /** @var int */
        return $this->entityManager->createQueryBuilder()
            ->update($class, 'r')
            ->set('r.'.$property, ':replacement')
            ->where(\sprintf('r.%1$s = :member AND LENGTH(r.%1$s) = LENGTH(:member)', $property))
            ->setParameter('replacement', $replacement)
            ->setParameter('member', $member)
            ->getQuery()
            ->execute();
    }
}
