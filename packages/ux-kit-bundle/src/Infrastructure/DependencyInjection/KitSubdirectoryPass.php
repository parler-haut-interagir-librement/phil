<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\UxKitBundle\Application\RecipeNames;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Names the recipes after the components subdirectory of the Symfony UX Toolkit, unless `phil_ux_kit.components`
 * says it. The parameter of the Toolkit exists only while the container is built.
 */
final readonly class KitSubdirectoryPass implements CompilerPassInterface
{
    private const string TOOLKIT_SUBDIRECTORY = '.ux_toolkit.components.subdirectory';

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        $names = $container->getDefinition(RecipeNames::class);

        if (null !== $names->getArgument(0)) {
            return;
        }

        $subdirectory = $container->hasParameter(self::TOOLKIT_SUBDIRECTORY) ? $container->getParameter(self::TOOLKIT_SUBDIRECTORY) : null;
        $names->setArgument(0, \is_string($subdirectory) ? $subdirectory : '');
    }
}
