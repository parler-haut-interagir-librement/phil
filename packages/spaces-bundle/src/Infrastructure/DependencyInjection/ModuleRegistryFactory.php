<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Infrastructure\DependencyInjection;

use Phil\Spaces\ModuleDefinition;
use Phil\Spaces\ModuleRegistry;

/**
 * The registry of the modules: those of the configuration first, then the tagged services.
 */
final class ModuleRegistryFactory
{
    private function __construct()
    {
    }

    /**
     * @param list<array<mixed>>         $configured
     * @param iterable<ModuleDefinition> $services
     */
    public static function create(array $configured, iterable $services): ModuleRegistry
    {
        return new ModuleRegistry([
            ...array_map(ModuleDefinition::fromArray(...), $configured),
            ...iterator_to_array($services, false),
        ]);
    }
}
