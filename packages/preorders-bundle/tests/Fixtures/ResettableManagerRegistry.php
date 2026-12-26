<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Tests\Fixtures;

use Closure;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\AbstractManagerRegistry;
use Override;
use ReflectionClass;

/**
 * One entity manager, reset in place as the registry of DoctrineBundle does: the services that hold it get the new one.
 */
final class ResettableManagerRegistry extends AbstractManagerRegistry
{
    public readonly EntityManager $entityManager;

    /** @var list<string> */
    public array $resets = [];

    /**
     * @param Closure(): EntityManager $factory
     */
    public function __construct(
        private readonly Closure $factory,
    ) {
        parent::__construct('ORM', ['default' => 'connection'], ['default' => 'manager', 'shop' => 'manager'], 'default', 'default', EntityManagerInterface::class);

        $this->entityManager = new ReflectionClass(EntityManager::class)->newLazyProxy($factory);
    }

    #[Override]
    protected function getService(string $name): object
    {
        return $this->entityManager;
    }

    #[Override]
    protected function resetService(string $name): void
    {
        $this->resets[] = $name;
        new ReflectionClass(EntityManager::class)->resetAsLazyProxy($this->entityManager, $this->factory);
    }
}
