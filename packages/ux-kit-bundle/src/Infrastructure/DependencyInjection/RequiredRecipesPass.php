<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\UxKitBundle\Infrastructure\Twig\RequiredRecipes;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Gathers the recipes the registered bundles declare under `extra.phil-ux-kit.recipes` of their `composer.json`. That
 * file is read rather than `installed.json`, which also lists the packages installed but not registered. The recipes the
 * kit calls itself, for its showcase, are those the definition already holds.
 */
final readonly class RequiredRecipesPass implements CompilerPassInterface
{
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(RequiredRecipes::class)) {
            return;
        }

        $definition = $container->getDefinition(RequiredRecipes::class);
        $bundles = $container->hasParameter('kernel.bundles_metadata') ? $container->getParameter('kernel.bundles_metadata') : [];
        /** @var array<string, list<string>> $own */
        $own = $definition->getArgument(0);
        $packages = array_map(static fn (array $names): array => array_combine($names, $names), $own);

        foreach (\is_array($bundles) ? $bundles : [] as $bundle => $metadata) {
            $path = \is_array($metadata) ? $metadata['path'] ?? null : null;
            $file = \is_string($path) ? $this->composerFile($path) : null;

            if (null === $file) {
                continue;
            }

            $container->addResource(new FileResource($file));

            foreach ($this->declared($file, (string) $bundle) as [$recipe, $package]) {
                $packages[$recipe][$package] = $package;
            }
        }

        ksort($packages);
        $definition->setArgument(0, array_map(array_values(...), $packages));
    }

    /**
     * The path of a bundle is the root of its package, or `src/` when its class extends the older `Bundle`.
     */
    private function composerFile(string $path): ?string
    {
        foreach ([$path, \dirname($path)] as $directory) {
            if (is_file($directory.'/composer.json')) {
                return $directory.'/composer.json';
            }
        }

        return null;
    }

    /**
     * @return list<array{string, string}> each recipe with the name of the package
     */
    private function declared(string $file, string $bundle): array
    {
        $composer = json_decode((string) file_get_contents($file), true);
        $composer = \is_array($composer) ? $composer : [];

        $package = \is_string($composer['name'] ?? null) ? $composer['name'] : $bundle;
        $extra = \is_array($composer['extra'] ?? null) ? $composer['extra'] : [];
        $kit = \is_array($extra['phil-ux-kit'] ?? null) ? $extra['phil-ux-kit'] : [];
        $recipes = \is_array($kit['recipes'] ?? null) ? $kit['recipes'] : [];
        $declared = [];

        foreach ($recipes as $recipe) {
            if (\is_string($recipe)) {
                $declared[] = [$recipe, $package];
            }
        }

        return $declared;
    }
}
