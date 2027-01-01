<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\ProfilesBundle\Domain\Contract\ProfileRepositoryInterface;
use Phil\ProfilesBundle\Domain\Model\DisplayNameChange;
use Phil\ProfilesBundle\Domain\Model\Profile;
use Phil\ProfilesBundle\Domain\Model\ProfileField;

/**
 * The profiles, their fields and their history of names in Doctrine: each write is flushed before the method returns. A
 * member is compared with the length of the identifier too: `utf8mb4_bin` ignores final spaces, which PHP does not.
 */
final readonly class DoctrineProfileRepository implements ProfileRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function find(string $member): ?Profile
    {
        $profile = $this->entityManager->find(Profile::class, $member);

        return $profile?->member() === $member ? $profile : null;
    }

    #[Override]
    public function save(Profile $profile): void
    {
        $this->entityManager->persist($profile);
        $this->entityManager->flush();
    }

    #[Override]
    public function markVerified(string $member, array $verified, DateTimeImmutable $at): ?Profile
    {
        return $this->entityManager->wrapInTransaction(function () use ($member, $verified, $at): ?Profile {
            // The identity map holds the profile as read before the fetches: flushed, its stale links would come back.
            // Forgotten, it is read again from its row, locked until the commit so that no change slips in between.
            $known = $this->entityManager->getUnitOfWork()->tryGetById($member, Profile::class);

            if ($known instanceof Profile) {
                $this->entityManager->detach($known);
            }

            $profile = $this->entityManager->find(Profile::class, $member, LockMode::PESSIMISTIC_WRITE);

            if ($profile?->member() !== $member) {
                return null;
            }

            $profile->markVerified($verified, $at);

            return $profile;
        });
    }

    #[Override]
    public function remove(string $member): void
    {
        $this->entityManager->wrapInTransaction(function () use ($member): void {
            foreach ($this->fields($member) as $field) {
                $this->entityManager->remove($field);
            }

            $profile = $this->find($member);

            if ($profile instanceof Profile) {
                $this->entityManager->remove($profile);
            }

            $this->entityManager->createQueryBuilder()
                ->delete(DisplayNameChange::class, 'c')
                ->where('c.member = :member AND LENGTH(c.member) = LENGTH(:member)')
                ->setParameter('member', $member)
                ->getQuery()
                ->execute();
        });
    }

    #[Override]
    public function fields(string $member): array
    {
        /** @var list<ProfileField> */
        return $this->entityManager->createQueryBuilder()
            ->select('f')
            ->from(ProfileField::class, 'f')
            ->where('f.member = :member AND LENGTH(f.member) = LENGTH(:member)')
            ->setParameter('member', $member)
            ->orderBy('f.name')
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function field(string $member, string $name): ?ProfileField
    {
        $field = $this->entityManager->find(ProfileField::class, ['member' => $member, 'name' => $name]);

        return $field?->member() === $member ? $field : null;
    }

    #[Override]
    public function saveField(ProfileField $field): void
    {
        $this->entityManager->persist($field);
        $this->entityManager->flush();
    }

    #[Override]
    public function removeField(ProfileField $field): void
    {
        $this->entityManager->remove($field);
        $this->entityManager->flush();
    }

    #[Override]
    public function directory(array $audiences, array $filters, int $limit, int $offset): array
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('p')
            ->from(Profile::class, 'p')
            ->where('p.listed = true')
            ->andWhere('p.audience IN (:audiences)')
            ->setParameter('audiences', $audiences);
        $index = 0;

        foreach ($filters as $name => $key) {
            $query->andWhere(\sprintf(
                'EXISTS (SELECT f%1$d.name FROM %2$s f%1$d WHERE f%1$d.member = p.member AND LENGTH(f%1$d.member) = LENGTH(p.member) AND f%1$d.name = :name%1$d AND f%1$d.filterKey = :key%1$d AND f%1$d.audience IN (:audiences))',
                $index,
                ProfileField::class,
            ))
                ->setParameter('name'.$index, $name)
                ->setParameter('key'.$index, $key);
            ++$index;
        }

        /** @var list<Profile> */
        return $query
            ->orderBy('p.sortKey')
            ->addOrderBy('p.member')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function addNameChange(DisplayNameChange $change, int $keep): void
    {
        $this->entityManager->persist($change);
        $this->entityManager->flush();

        /** @var list<string> $older */
        $older = $this->entityManager->createQueryBuilder()
            ->select('c.id')
            ->from(DisplayNameChange::class, 'c')
            ->where('c.member = :member AND LENGTH(c.member) = LENGTH(:member)')
            ->setParameter('member', $change->member())
            ->orderBy('c.changedAt', 'DESC')
            ->addOrderBy('c.id', 'DESC')
            ->setFirstResult($keep)
            ->setMaxResults(1000)
            ->getQuery()
            ->getSingleColumnResult();

        if ([] !== $older) {
            $this->entityManager->createQueryBuilder()
                ->delete(DisplayNameChange::class, 'c')
                ->where('c.id IN (:ids)')
                ->setParameter('ids', $older)
                ->getQuery()
                ->execute();
        }
    }

    #[Override]
    public function nameChanges(string $member, int $limit): array
    {
        /** @var list<DisplayNameChange> */
        return $this->entityManager->createQueryBuilder()
            ->select('c')
            ->from(DisplayNameChange::class, 'c')
            ->where('c.member = :member AND LENGTH(c.member) = LENGTH(:member)')
            ->setParameter('member', $member)
            ->orderBy('c.changedAt', 'DESC')
            ->addOrderBy('c.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
