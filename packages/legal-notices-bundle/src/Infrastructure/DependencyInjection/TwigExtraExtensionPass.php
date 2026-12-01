<?php

declare(strict_types=1);

namespace Phil\LegalNoticesBundle\Infrastructure\DependencyInjection;

use Override;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Keeps one extension of a Twig extra in Twig, twig/intl-extra or twig/string-extra: the bundle's own is removed when
 * another Twig extension of that class is registered, the one of TwigExtraBundle with that part enabled or the
 * application's own. Twig refuses the same extension twice.
 *
 * It runs before the pass of TwigBundle that adds the extensions to the environment.
 */
final readonly class TwigExtraExtensionPass implements CompilerPassInterface
{
    /**
     * @param string       $id    the service of the bundle's own extension
     * @param class-string $class the class of that extension
     */
    public function __construct(
        private string $id,
        private string $class,
    ) {
    }

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        $others = array_filter(
            array_keys($container->findTaggedServiceIds('twig.extension')),
            fn (string $id): bool => $this->id !== $id && $this->isOfClass($container, $id),
        );

        if ([] !== $others) {
            $container->removeDefinition($this->id);
        }
    }

    private function isOfClass(ContainerBuilder $container, string $id): bool
    {
        $class = $container->getParameterBag()->resolveValue($container->findDefinition($id)->getClass() ?? $id);

        return $this->class === $class;
    }
}
