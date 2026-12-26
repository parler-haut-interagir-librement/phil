<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Infrastructure\Doctrine;

use Closure;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Phil\PodcastBundle\Domain\Exception\NotFound;
use Phil\PodcastBundle\Domain\Exception\PodcastException;

/**
 * Work on one row under its write lock, in one transaction. A refusal rolls back and lets go of the entity, so that a
 * change half made is never flushed later; the entity manager stays open.
 *
 * @internal
 */
final readonly class LockedRow
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @template TEntity of object
     *
     * @param class-string<TEntity>  $class
     * @param Closure(TEntity): void $work
     *
     * @return TEntity
     *
     * @throws NotFound
     */
    public function with(string $class, string $id, string $what, Closure $work): object
    {
        return $this->entityManager->getConnection()->transactional(function () use ($class, $id, $what, $work): object {
            // A query, where `find()` hands back an entity already loaded even when its row was deleted since.
            $entity = $this->entityManager->createQueryBuilder()
                ->select('e')
                ->from($class, 'e')
                ->where('e.id = :id')
                ->setParameter('id', strtolower($id))
                ->getQuery()
                ->setHint(Query::HINT_REFRESH, true)
                ->setLockMode(LockMode::PESSIMISTIC_WRITE)
                ->getOneOrNullResult();

            if (!$entity instanceof $class) {
                throw NotFound::of($what);
            }

            try {
                $work($entity);
            } catch (PodcastException $podcastException) {
                $this->entityManager->detach($entity);

                throw $podcastException;
            }

            $this->entityManager->flush();

            return $entity;
        });
    }
}
