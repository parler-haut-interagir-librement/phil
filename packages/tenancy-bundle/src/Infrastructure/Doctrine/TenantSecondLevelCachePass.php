<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\Doctrine;

use Override;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * Wraps the factory of the second-level cache of every entity manager in {@see TenantSecondLevelCacheFactory}.
 *
 * DoctrineBundle gives the factory to the configuration as a definition, not as a reference to its service: decorating
 * the service would change nothing, so the argument of the call is replaced.
 */
final class TenantSecondLevelCachePass implements CompilerPassInterface
{
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        $managers = $container->hasParameter('doctrine.entity_managers') ? $container->getParameter('doctrine.entity_managers') : [];

        foreach (array_keys(\is_array($managers) ? $managers : []) as $name) {
            $id = \sprintf('doctrine.orm.%s_second_level_cache.cache_configuration', $name);

            if ($container->hasDefinition($id)) {
                $this->wrap($container->getDefinition($id));
            }
        }
    }

    private function wrap(Definition $configuration): void
    {
        /** @var list<array{string, array<array-key, mixed>}> $calls */
        $calls = $configuration->getMethodCalls();

        foreach ($calls as $index => [$method, $arguments]) {
            if ('setCacheFactory' === $method) {
                $calls[$index][1] = [new Definition(TenantSecondLevelCacheFactory::class, $arguments)];
            }
        }

        $configuration->setMethodCalls($calls);
    }
}
