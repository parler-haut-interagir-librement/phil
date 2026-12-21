<?php

declare(strict_types=1);

namespace Phil\IncidentModeBundle\Infrastructure\Twig;

/**
 * The names the recipes of the kit are installed under, in the subdirectory of the application's components
 * directory: with `ui`, `Button` is `ui:Button`.
 */
final readonly class KitComponents
{
    private string $prefix;

    public function __construct(string $subdirectory = '')
    {
        $path = trim($subdirectory, '/');
        $this->prefix = '' === $path ? '' : str_replace('/', ':', $path).':';
    }

    public function name(string $recipe): string
    {
        return $this->prefix.$recipe;
    }
}
