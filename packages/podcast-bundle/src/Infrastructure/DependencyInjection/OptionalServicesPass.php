<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\PodcastBundle\Infrastructure\Cache\CachedSalts;
use Phil\PodcastBundle\Infrastructure\Http\PodcastPageController;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Leaves out the services whose collaborators the application did not enable: the pages without Twig and the translator,
 * the count of the downloads without a cache.
 */
final readonly class OptionalServicesPass implements CompilerPassInterface
{
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if ($container->hasDefinition(PodcastPageController::class) && (!$container->has('twig') || !$container->has('translator'))) {
            $container->removeDefinition(PodcastPageController::class);
        }

        $pool = $container->hasDefinition(CachedSalts::class) ? $container->getDefinition(CachedSalts::class)->getArgument(0) : null;

        if ($pool instanceof Reference && !$container->has((string) $pool)) {
            $container->removeDefinition(CachedSalts::class);
            $container->removeDefinition(PodcastServices::SALTS);
            $container->removeDefinition(PodcastServices::ANONYMIZER);
        }
    }
}
