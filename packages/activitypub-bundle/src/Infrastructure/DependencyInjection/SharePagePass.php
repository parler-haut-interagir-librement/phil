<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\DependencyInjection;

use LogicException;
use Override;
use Phil\ActivitypubBundle\Infrastructure\Http\ShareController;
use Phil\UxKitBundle\Application\RecipeNames;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Stops the build when the share page is asked for without what draws it, rather than its first reader.
 */
final readonly class SharePagePass implements CompilerPassInterface
{
    private const array NEEDS = [
        'twig' => 'symfony/twig-bundle',
        'translator' => 'symfony/translation',
        'ux.twig_component.component_factory' => 'symfony/ux-twig-component',
        RecipeNames::class => 'phil/ux-kit-bundle',
    ];

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(ShareController::class)) {
            return;
        }

        $missing = array_filter(self::NEEDS, static fn (string $service): bool => !$container->has($service), \ARRAY_FILTER_USE_KEY);

        if ([] !== $missing) {
            throw new LogicException(\sprintf('"phil_activitypub.share" shows a page: install and enable %s, or leave the option out.', implode(', ', $missing)));
        }
    }
}
