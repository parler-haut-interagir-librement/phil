<?php

declare(strict_types=1);

namespace Phil\RouteAccessCheckBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\RouteAccessCheck\Production\ProductionSettings;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Tells the production settings whether the profiler is enabled and which proxies are trusted, once FrameworkBundle has
 * read its configuration: it defines the profiler service, and the kernel.trusted_proxies parameter, only when they are
 * configured.
 */
final class ProductionReviewPass implements CompilerPassInterface
{
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(ProductionSettings::class)) {
            return;
        }

        $container->getDefinition(ProductionSettings::class)
            ->replaceArgument(1, $container->has('profiler'))
            ->replaceArgument(2, $container->hasParameter('kernel.trusted_proxies') ? '%kernel.trusted_proxies%' : '');
    }
}
