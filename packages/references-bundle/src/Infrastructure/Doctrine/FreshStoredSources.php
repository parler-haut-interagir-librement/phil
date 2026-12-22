<?php

declare(strict_types=1);

namespace Phil\ReferencesBundle\Infrastructure\Doctrine;

use Doctrine\Common\EventManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\ReferencesBundle\Infrastructure\Doctrine\Contract\StoredSources;

/**
 * Reads a source through an entity manager of its own, on the same connection: the application's entities are never
 * refreshed behind its back, and its filters hide no source.
 */
final readonly class FreshStoredSources implements StoredSources
{
    #[Override]
    public function read(EntityManagerInterface $entityManager, object $source): ?object
    {
        // The flush has just put the copy in memory, maybe stale, into the second-level cache.
        $configuration = clone $entityManager->getConfiguration();
        $configuration->setSecondLevelCacheEnabled(false);

        $metadata = $entityManager->getClassMetadata($source::class);

        $eventManager = $entityManager->getEventManager();

        return new EntityManager($entityManager->getConnection(), $configuration, $eventManager instanceof EventManager ? $eventManager : null)
            ->find($metadata->getName(), $metadata->getIdentifierValues($source));
    }
}
