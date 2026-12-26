<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\PodcastBundle\Infrastructure\Cache\CachedSalts;
use Phil\PodcastBundle\Infrastructure\Http\PodcastPageController;
use Phil\UxKitBundle\Application\RecipeNames;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Leaves out the services whose collaborators the application did not enable: the pages without Twig, the translator,
 * Twig Component and the bundle of the kit, the count of the downloads without a cache.
 */
final readonly class OptionalServicesPass implements CompilerPassInterface
{
    private const array PAGE_SERVICES = ['twig', 'translator', 'ux.twig_component.component_factory', RecipeNames::class];

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if ($container->hasDefinition(PodcastPageController::class) && !array_all(self::PAGE_SERVICES, $container->has(...))) {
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
