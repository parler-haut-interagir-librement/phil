<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Doctrine;

use Closure;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Phil\SpeakersBundle\Domain\Exception\NotFound;
use Phil\SpeakersBundle\Domain\Text;
use Throwable;

/**
 * Work on one row under its write lock, in one transaction. A failure rolls back and lets go of the entity, so that a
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
     * @template TResult
     *
     * @param class-string<TEntity>     $class
     * @param Closure(TEntity): TResult $work
     *
     * @return TResult
     *
     * @throws NotFound
     */
    public function with(string $class, string $id, string $what, Closure $work): mixed
    {
        if (!Text::isKey($id)) {
            throw NotFound::of($what);
        }

        return $this->entityManager->getConnection()->transactional(function () use ($class, $id, $what, $work): mixed {
            // Not find(): for an entity already in memory, it says nothing of a row deleted since.
            $entity = $this->entityManager->createQueryBuilder()
                ->select('e')
                ->from($class, 'e')
                ->where('e.id = :id')
                ->setParameter('id', $id)
                ->getQuery()
                ->setLockMode(LockMode::PESSIMISTIC_WRITE)
                ->setHint(Query::HINT_REFRESH, true)
                ->getOneOrNullResult();

            if (!$entity instanceof $class) {
                throw NotFound::of($what);
            }

            try {
                $result = $work($entity);
            } catch (Throwable $throwable) {
                $this->entityManager->detach($entity);

                throw $throwable;
            }

            $this->entityManager->flush();

            return $result;
        });
    }
}
