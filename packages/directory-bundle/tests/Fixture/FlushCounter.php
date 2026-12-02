<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Fixture;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;

/**
 * Counts the flushes of an entity manager: `onFlush` is dispatched by every one, even by one with nothing to write.
 */
final class FlushCounter
{
    public int $count = 0;

    public function __construct(EntityManagerInterface $manager)
    {
        $manager->getEventManager()->addEventListener([Events::onFlush], $this);
    }

    public function onFlush(): void
    {
        ++$this->count;
    }
}
