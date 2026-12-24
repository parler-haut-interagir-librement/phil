<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Infrastructure\Twig;

use Phil\UxKitBundle\Application\RecipeNames;
use Twig\Attribute\AsTwigFunction;

/**
 * `phil_ux_kit('Button')`, the name of a component of the kit in the application, for the templates of the bundles:
 * the Toolkit rewrites the names in the files it copies, never those in a bundle.
 */
final readonly class KitExtension
{
    public function __construct(
        private RecipeNames $names,
    ) {
    }

    #[AsTwigFunction(name: 'phil_ux_kit')]
    public function name(string $recipe): string
    {
        return $this->names->name($recipe);
    }
}
