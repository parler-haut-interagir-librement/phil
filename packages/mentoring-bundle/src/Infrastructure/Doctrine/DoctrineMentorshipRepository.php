<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Override;
use Phil\MentoringBundle\Domain\Contract\MentorshipRepositoryInterface;
use Phil\MentoringBundle\Domain\Model\Mentorship;
use Phil\MentoringBundle\Domain\Model\Program;
use Phil\MentoringBundle\Domain\Status\MentorshipStatus;
use SortDirection;

/**
 * The mentorships with Doctrine. A participant is compared with the length of the identifier too: `utf8mb4_bin` ignores
 * final spaces, which PHP does not.
 */
final readonly class DoctrineMentorshipRepository implements MentorshipRepositoryInterface
{
    private const array LIVE = [MentorshipStatus::Proposed->value, MentorshipStatus::Active->value];

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function get(string $id): ?Mentorship
    {
        return $this->entityManager->find(Mentorship::class, $id);
    }

    #[Override]
    public function save(Mentorship $mentorship): void
    {
        $this->entityManager->persist($mentorship);
        $this->entityManager->flush();
    }

    #[Override]
    public function live(Program $program, string $mentor, string $mentee): ?Mentorship
    {
        /** @var ?Mentorship */
        return $this->liveIn($program)
            ->andWhere('m.mentor = :mentor AND LENGTH(m.mentor) = LENGTH(:mentor)')
            ->andWhere('m.mentee = :mentee AND LENGTH(m.mentee) = LENGTH(:mentee)')
            ->setParameter('mentor', $mentor)
            ->setParameter('mentee', $mentee)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    #[Override]
    public function liveOfMentee(Program $program, string $mentee): ?Mentorship
    {
        /** @var ?Mentorship */
        return $this->liveIn($program)
            ->andWhere('m.mentee = :mentee AND LENGTH(m.mentee) = LENGTH(:mentee)')
            ->setParameter('mentee', $mentee)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    #[Override]
    public function liveCounts(Program $program, array $mentors): array
    {
        if ([] === $mentors) {
            return [];
        }

        /** @var list<array{mentor: string, live: int|string}> $rows */
        $rows = $this->liveIn($program)
            ->select('m.mentor AS mentor', 'LENGTH(m.mentor) AS HIDDEN size', 'COUNT(m.id) AS live')
            ->andWhere('m.mentor IN (:mentors)')
            ->groupBy('m.mentor', 'size')
            ->setParameter('mentors', $mentors)
            ->getQuery()
            ->getArrayResult();

        $counts = [];

        foreach ($rows as $row) {
            $counts[$row['mentor']] = (int) $row['live'];
        }

        return $counts;
    }

    #[Override]
    public function ofParticipant(string $participant, int $limit): array
    {
        /** @var list<Mentorship> */
        return $this->entityManager->createQueryBuilder()
            ->select('m')
            ->from(Mentorship::class, 'm')
            ->where('(m.mentor = :participant AND LENGTH(m.mentor) = LENGTH(:participant)) OR (m.mentee = :participant AND LENGTH(m.mentee) = LENGTH(:participant))')
            ->orderBy('m.proposedAt', SortDirection::Descending)
            ->addOrderBy('m.id', SortDirection::Descending)
            ->setParameter('participant', $participant)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function involving(string $participant, int $limit, ?string $after = null, bool $live = false): array
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('m')
            ->from(Mentorship::class, 'm')
            ->where('(m.mentor = :participant AND LENGTH(m.mentor) = LENGTH(:participant)) OR (m.mentee = :participant AND LENGTH(m.mentee) = LENGTH(:participant))')
            ->andWhere('m.id > :after')
            ->setParameter('participant', $participant)
            ->setParameter('after', $after ?? '')
            ->orderBy('m.id')
            ->setMaxResults($limit);

        if ($live) {
            $query->andWhere('m.status IN (:live)')->setParameter('live', self::LIVE);
        }

        /** @var list<Mentorship> */
        return $query->getQuery()->getResult();
    }

    private function liveIn(Program $program): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select('m')
            ->from(Mentorship::class, 'm')
            ->where('m.program = :program')
            ->andWhere('m.status IN (:live)')
            ->setParameter('program', $program->id)
            ->setParameter('live', self::LIVE);
    }
}
