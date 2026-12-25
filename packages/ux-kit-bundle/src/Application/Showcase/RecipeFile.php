<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Application\Showcase;

/**
 * A file a recipe copies into the application.
 */
final readonly class RecipeFile
{
    public function __construct(
        public string $path,
        public string $language,
        public string $contents,
    ) {
    }
}
