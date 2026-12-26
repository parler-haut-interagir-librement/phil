<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Infrastructure\Doctrine;

use Closure;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\PodcastBundle\Domain\Contract\PodcastRepository;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Exception\NotFound;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\PodcastBundle\Domain\Model\PrivateFeed;

/**
 * The podcasts, in the table `phil_podcast_show`.
 */
final readonly class DoctrinePodcastRepository implements PodcastRepository
{
    private LockedRow $rows;

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
        $this->rows = new LockedRow($entityManager);
    }

    #[Override]
    public function add(Podcast $podcast): void
    {
        $this->entityManager->persist($podcast);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $uniqueConstraintViolationException) {
            // Taken at the same instant by another request, past the check of the caller.
            throw InputRefused::because(Refusal::SlugTaken, previous: $uniqueConstraintViolationException);
        }
    }

    #[Override]
    public function get(string $id): ?Podcast
    {
        return $this->entityManager->find(Podcast::class, strtolower($id));
    }

    #[Override]
    public function bySlug(string $slug): ?Podcast
    {
        return $this->entityManager->getRepository(Podcast::class)->findOneBy(['slug' => $slug]);
    }

    #[Override]
    public function all(int $limit, int $offset): array
    {
        return $this->entityManager->getRepository(Podcast::class)->findBy([], ['slug' => 'ASC'], $limit, $offset);
    }

    #[Override]
    public function change(string $id, Closure $change): Podcast
    {
        return $this->rows->with(Podcast::class, $id, 'podcast', $change);
    }

    #[Override]
    public function remove(string $id): bool
    {
        try {
            $this->rows->with(Podcast::class, $id, 'podcast', function (Podcast $podcast): void {
                $this->entityManager->createQueryBuilder()
                    ->delete(PrivateFeed::class, 'f')
                    ->where('f.podcast = :podcast')
                    ->setParameter('podcast', $podcast->id)
                    ->getQuery()
                    ->execute();
                $this->entityManager->remove($podcast);
            });

            return true;
        } catch (NotFound) {
            return false;
        }
    }
}
