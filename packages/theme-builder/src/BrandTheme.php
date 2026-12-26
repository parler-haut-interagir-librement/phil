<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder;

use Phil\ThemeBuilder\Exception\InaccessibleTheme;
use Phil\UxCss\Contrast\Violation;

/**
 * A role painted in a brand colour: the overrides of its tokens, and what the contrast rule found on the whole theme
 * once they apply.
 */
final readonly class BrandTheme
{
    /**
     * @param array<string, string> $declarations      the custom properties overridden, by name
     * @param list<Violation>       $violations
     * @param bool                  $usesContrastColor whether `on-loud` fell back to white or black, the theme's own
     *                                                 tone not reaching 4.5:1 on the brand colour in every state
     * @param bool                  $lightenedInDark   whether the dark scheme shows a lighter colour of the same hue,
     *                                                 the one typed being lost on its surfaces
     */
    public function __construct(
        public string $role,
        public array $declarations,
        public array $violations,
        public bool $usesContrastColor,
        public bool $lightenedInDark,
    ) {
    }

    public function isAccessible(): bool
    {
        return [] === $this->violations;
    }

    /**
     * The overrides as a stylesheet, to load after the tokens of phil-ux.
     *
     * @throws InaccessibleTheme
     */
    public function css(): string
    {
        if ([] !== $this->violations) {
            throw InaccessibleTheme::because($this->violations);
        }

        $lines = [];

        foreach ($this->declarations as $name => $value) {
            $lines[] = \sprintf('    %s: %s;', $name, $value);
        }

        return ":root {\n".implode("\n", $lines)."\n}\n";
    }
}
