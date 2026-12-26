<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Doctrine;

use Closure;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Phil\SpeakersBundle\Domain\Exception\NotFound;
use Phil\SpeakersBundle\Domain\Exception\SpeakersException;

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
        return $this->entityManager->getConnection()->transactional(function () use ($class, $id, $what, $work): mixed {
            $entity = $this->entityManager->find($class, $id, LockMode::PESSIMISTIC_WRITE) ?? throw NotFound::of($what);

            try {
                $result = $work($entity);
            } catch (SpeakersException $refused) {
                $this->entityManager->detach($entity);

                throw $refused;
            }

            $this->entityManager->flush();

            return $result;
        });
    }
}
