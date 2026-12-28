<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Infrastructure\Doctrine;

use Closure;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\MentoringBundle\Domain\Contract\ProfileRepositoryInterface;
use Phil\MentoringBundle\Domain\Model\Profile;
use Phil\MentoringBundle\Domain\Model\Program;
use Phil\MentoringBundle\Domain\Status\Role;
use SortDirection;
use Throwable;

/**
 * The profiles with Doctrine. `exclusively()` runs its work in a transaction that first updates the profile's row, then
 * reads the profile again: the database holds the other requests on the profile until it commits, and the work sees
 * what another request may have changed. A refusal rolls the transaction back and leaves the entity manager open. A
 * participant is compared with the length of the identifier too: `utf8mb4_bin` ignores final spaces, which PHP does
 * not.
 */
final readonly class DoctrineProfileRepository implements ProfileRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function get(string $id): ?Profile
    {
        return $this->entityManager->find(Profile::class, $id);
    }

    #[Override]
    public function save(Profile $profile): void
    {
        $this->entityManager->persist($profile);
        $this->entityManager->flush();
    }

    #[Override]
    public function remove(Profile $profile): void
    {
        $this->entityManager->remove($profile);
        $this->entityManager->flush();
    }

    #[Override]
    public function find(Program $program, string $participant, Role $role): ?Profile
    {
        $profile = $this->entityManager->getRepository(Profile::class)->findOneBy(['program' => $program->id, 'participant' => $participant, 'role' => $role]);

        return $profile?->participant() === $participant ? $profile : null;
    }

    #[Override]
    public function openMentors(Program $program, int $limit): array
    {
        /** @var list<Profile> */
        return $this->entityManager->createQueryBuilder()
            ->select('p')
            ->from(Profile::class, 'p')
            ->where('p.program = :program')
            ->andWhere('p.role = :role')
            ->andWhere('p.open = true')
            ->orderBy('p.createdAt', SortDirection::Ascending)
            ->addOrderBy('p.id', SortDirection::Ascending)
            ->setParameter('program', $program->id)
            ->setParameter('role', Role::Mentor->value)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function ofParticipant(string $participant): array
    {
        /** @var list<Profile> */
        return $this->entityManager->createQueryBuilder()
            ->select('p')
            ->from(Profile::class, 'p')
            ->where('p.participant = :participant AND LENGTH(p.participant) = LENGTH(:participant)')
            ->orderBy('p.id', SortDirection::Ascending)
            ->setParameter('participant', $participant)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function exclusively(Profile $profile, Closure $work): mixed
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $connection->executeStatement('UPDATE '.Profile::TABLE.' SET claims = claims + 1 WHERE id = ?', [$profile->id]);
            $this->entityManager->refresh($profile);
            $result = $work();
        } catch (Throwable $throwable) {
            $connection->rollBack();

            throw $throwable;
        }

        $connection->commit();

        return $result;
    }
}
