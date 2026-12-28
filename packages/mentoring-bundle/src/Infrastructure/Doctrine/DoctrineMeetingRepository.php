<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\MentoringBundle\Domain\Contract\MeetingRepositoryInterface;
use Phil\MentoringBundle\Domain\Model\Meeting;
use Phil\MentoringBundle\Domain\Model\Mentorship;
use SortDirection;

/**
 * The meetings with Doctrine. A participant is compared with the length of the identifier too: `utf8mb4_bin` ignores
 * final spaces, which PHP does not.
 */
final readonly class DoctrineMeetingRepository implements MeetingRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function save(Meeting $meeting): void
    {
        $this->entityManager->persist($meeting);
        $this->entityManager->flush();
    }

    #[Override]
    public function last(Mentorship $mentorship): ?Meeting
    {
        return $this->ofMentorship($mentorship, 1)[0] ?? null;
    }

    #[Override]
    public function ofMentorship(Mentorship $mentorship, int $limit): array
    {
        /** @var list<Meeting> */
        return $this->entityManager->createQueryBuilder()
            ->select('m')
            ->from(Meeting::class, 'm')
            ->where('m.mentorship = :mentorship')
            ->orderBy('m.endsAt', SortDirection::Descending)
            ->addOrderBy('m.id', SortDirection::Descending)
            ->setParameter('mentorship', $mentorship->id)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function involving(string $participant, int $limit, ?string $after = null): array
    {
        /** @var list<Meeting> */
        return $this->entityManager->createQueryBuilder()
            ->select('t')
            ->from(Meeting::class, 't')
            ->join('t.mentorship', 'm')
            ->where('(m.mentor = :participant AND LENGTH(m.mentor) = LENGTH(:participant)) OR (m.mentee = :participant AND LENGTH(m.mentee) = LENGTH(:participant))')
            ->andWhere('t.id > :after')
            ->setParameter('participant', $participant)
            ->setParameter('after', $after ?? '')
            ->orderBy('t.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
