<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\MentoringBundle\Domain\Contract\NoteRepositoryInterface;
use Phil\MentoringBundle\Domain\Model\Mentorship;
use Phil\MentoringBundle\Domain\Model\Note;
use Phil\MentoringBundle\Domain\Status\Visibility;
use SortDirection;

/**
 * The notes with Doctrine. The query that reads a mentorship's notes leaves out the other person's private ones itself:
 * they never reach PHP. An author is compared with the length of the identifier too: `utf8mb4_bin` ignores final
 * spaces, which PHP does not.
 */
final readonly class DoctrineNoteRepository implements NoteRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function save(Note $note): void
    {
        $this->entityManager->persist($note);
        $this->entityManager->flush();
    }

    #[Override]
    public function readBy(Mentorship $mentorship, string $participant, int $limit): array
    {
        /** @var list<Note> */
        return $this->entityManager->createQueryBuilder()
            ->select('n')
            ->from(Note::class, 'n')
            ->where('n.mentorship = :mentorship')
            ->andWhere('(n.author = :participant AND LENGTH(n.author) = LENGTH(:participant)) OR n.visibility = :shared')
            ->orderBy('n.createdAt', SortDirection::Descending)
            ->addOrderBy('n.id', SortDirection::Descending)
            ->setParameter('mentorship', $mentorship->id)
            ->setParameter('participant', $participant)
            ->setParameter('shared', Visibility::Shared->value)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function writtenBy(string $author, int $limit, ?string $after = null): array
    {
        /** @var list<Note> */
        return $this->entityManager->createQueryBuilder()
            ->select('n')
            ->from(Note::class, 'n')
            ->where('n.author = :author AND LENGTH(n.author) = LENGTH(:author)')
            ->andWhere('n.id > :after')
            ->setParameter('author', $author)
            ->setParameter('after', $after ?? '')
            ->orderBy('n.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function removeByAuthor(string $author): int
    {
        $removed = $this->entityManager->createQueryBuilder()
            ->delete(Note::class, 'n')
            ->where('n.author = :author AND LENGTH(n.author) = LENGTH(:author)')
            ->setParameter('author', $author)
            ->getQuery()
            ->execute();

        return \is_int($removed) ? $removed : 0;
    }
}
