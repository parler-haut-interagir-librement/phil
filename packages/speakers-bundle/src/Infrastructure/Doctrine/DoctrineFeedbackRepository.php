<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Override;
use Phil\SpeakersBundle\Domain\Contract\FeedbackRepository;
use Phil\SpeakersBundle\Domain\Model\Feedback;
use Phil\SpeakersBundle\Domain\Model\Talk;

/**
 * The feedback in the table `phil_speakers_feedback`.
 */
final readonly class DoctrineFeedbackRepository implements FeedbackRepository
{
    private LockedRow $rows;

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
        $this->rows = new LockedRow($entityManager);
    }

    #[Override]
    public function give(Feedback $feedback): void
    {
        // The lock of the talk puts two posts of the same person one after the other.
        $this->rows->with(Talk::class, $feedback->talk, 'talk', function () use ($feedback): void {
            $before = $this->entityManager->getRepository(Feedback::class)->findOneBy(['talk' => $feedback->talk, 'author' => $feedback->author]);

            if ($before instanceof Feedback) {
                $before->change($feedback->rating(), $feedback->comment(), $feedback->signature(), $feedback->givenAt());
            } else {
                $this->entityManager->persist($feedback);
            }
        });
    }

    #[Override]
    public function ofTalks(array $talks): array
    {
        if ([] === $talks) {
            return [];
        }

        $feedback = [];

        foreach ($this->entityManager->getRepository(Feedback::class)->findBy(['talk' => $talks], ['author' => 'ASC']) as $one) {
            $feedback[$one->talk][] = $one;
        }

        return $feedback;
    }

    #[Override]
    public function talks(string $after, int $limit): array
    {
        /** @var list<string> */
        return $this->entityManager->createQueryBuilder()
            ->select('DISTINCT f.talk')
            ->from(Feedback::class, 'f')
            ->where('f.talk > :after')
            ->setParameter('after', $after)
            ->orderBy('f.talk', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getSingleColumnResult();
    }

    #[Override]
    public function ofAuthors(array $authors): array
    {
        if ([] === $authors) {
            return [];
        }

        /** @var list<Feedback> */
        return $this->entityManager->createQueryBuilder()
            ->select('f')
            ->from(Feedback::class, 'f')
            ->where('f.author IN (:authors)')
            ->setParameter('authors', $authors)
            ->orderBy('f.givenAt', 'ASC')
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
    }

    #[Override]
    public function forgetAuthors(array $authors): int
    {
        $found = $this->ofAuthors($authors);

        foreach ($found as $feedback) {
            $this->entityManager->remove($feedback);
        }

        $this->entityManager->flush();

        return \count($found);
    }
}
