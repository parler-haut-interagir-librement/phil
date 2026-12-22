<?php

declare(strict_types=1);

namespace Phil\ReferencesBundle\Infrastructure\Doctrine\Contract;

use Doctrine\ORM\EntityManagerInterface;

/**
 * Reads a source as the database holds it, whatever the copy in memory says.
 */
interface StoredSources
{
    /**
     * @return object|null the stored source, another instance than the one given; `null` when its row is gone
     */
    public function read(EntityManagerInterface $entityManager, object $source): ?object;
}
