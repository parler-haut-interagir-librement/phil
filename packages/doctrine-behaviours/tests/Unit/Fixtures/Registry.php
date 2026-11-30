<?php

declare(strict_types=1);

namespace Phil\DoctrineBehaviours\Tests\Unit\Fixtures;

use Doctrine\Persistence\AbstractManagerRegistry;
use Doctrine\Persistence\ObjectManager;

/**
 * A registry of the entity managers a test builds, by name; the first is the default.
 */
final class Registry extends AbstractManagerRegistry
{
    /**
     * @param non-empty-array<string, ObjectManager> $objectManagers
     */
    public function __construct(
        private readonly array $objectManagers,
    ) {
        $names = array_combine(array_keys($objectManagers), array_keys($objectManagers));
        parent::__construct('test', [], $names, '', array_key_first($objectManagers));
    }

    protected function getService(string $name): ObjectManager
    {
        return $this->objectManagers[$name];
    }

    protected function resetService(string $name): void
    {
    }
}
