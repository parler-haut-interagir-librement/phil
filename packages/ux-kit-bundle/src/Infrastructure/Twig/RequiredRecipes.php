<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Infrastructure\Twig;

use FilesystemIterator;
use Override;
use Phil\UxKitBundle\Application\RecipeNames;
use Psr\Log\LoggerInterface;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\HttpKernel\CacheWarmer\CacheWarmerInterface;
use Symfony\UX\TwigComponent\ComponentTemplateFinderInterface;

/**
 * Warns of the recipes the bundles declare and the application has not installed, whose pages would fail only once
 * shown. A warmer that is not optional runs each time the container is built, at the first start after a deployment too.
 */
final readonly class RequiredRecipes implements CacheWarmerInterface
{
    private const string INSTALL = 'php bin/console ux:install %s --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle';

    /**
     * @param array<string, list<string>> $packages the packages that call each recipe
     * @param string                      $kit      the directory of the kit, which holds one directory per recipe
     */
    public function __construct(
        private array $packages,
        private string $kit,
        private RecipeNames $names,
        private ?ComponentTemplateFinderInterface $templates = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    #[Override]
    public function isOptional(): bool
    {
        return false;
    }

    /**
     * @return list<string>
     */
    #[Override]
    public function warmUp(string $cacheDir, ?string $buildDir = null): array
    {
        if (!$this->templates instanceof ComponentTemplateFinderInterface) {
            return [];
        }

        $lines = [];

        foreach ($this->packages as $recipe => $packages) {
            $problem = $this->problem($recipe, $this->templates);

            if (null !== $problem) {
                $lines[] = \sprintf('- %s, called by %s: %s', $recipe, implode(', ', $packages), $problem);
            }
        }

        if ([] !== $lines) {
            $this->logger?->warning("Recipes of the UX kit are missing from the application; the pages that call them fail.\n{recipes}\nWhen they are installed in a subdirectory, phil_ux_kit.components.subdirectory names it where the UX Toolkit is not installed.", ['recipes' => implode("\n", $lines)]);
        }

        return [];
    }

    private function problem(string $recipe, ComponentTemplateFinderInterface $templates): ?string
    {
        $components = $this->components($recipe);

        if ([] === $components) {
            return 'unknown to this version of the kit';
        }

        $missing = array_filter(
            array_map($this->names->name(...), $components),
            static fn (string $name): bool => null === $templates->findAnonymousComponentTemplate($name),
        );

        if ([] === $missing) {
            return null;
        }

        $command = \sprintf(self::INSTALL, $recipe);

        return \count($missing) === \count($components) ? $command : \sprintf('without %s; %s', implode(', ', $missing), $command);
    }

    /**
     * @return list<string> the components of a recipe, `Field:Label` for `Field/Label.html.twig`
     */
    private function components(string $recipe): array
    {
        $directory = $this->kit.'/'.$recipe.'/templates/components';

        // The name comes from the composer.json of any bundle: a path would lead out of the kit.
        if (1 !== preg_match('/^[a-z0-9-]+$/D', $recipe) || !is_dir($directory)) {
            return [];
        }

        $components = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            $components[] = str_replace('/', ':', substr($file->getPathname(), \strlen($directory) + 1, -\strlen('.html.twig')));
        }

        sort($components);

        return $components;
    }
}
