<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder;

use InvalidArgumentException;
use Phil\ThemeBuilder\Exception\InaccessibleTheme;
use Phil\UxCss\Contrast\Violation;
use Phil\UxCss\Token\TokenSheet;

/**
 * The overrides of a theme, what the contrast rule found once they apply, and the whole sheet they give.
 */
final readonly class Theme
{
    /**
     * @param array<string, string> $declarations the custom properties overridden, by name
     * @param list<Violation>       $violations
     * @param TokenSheet            $sheet        the tokens with the overrides
     */
    public function __construct(
        public array $declarations,
        public array $violations,
        public TokenSheet $sheet,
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

        return $this->rule(':root', $this->declarations);
    }

    /**
     * The theme on one part of a page, to preview it, even while it breaks the contrast rule. The tokens that read an
     * overridden one are declared again: on `:root`, they already hold the colour they had there.
     *
     * @param string $selector a selector of the application, never a text a person typed
     */
    public function scopedCss(string $selector): string
    {
        if ('' === trim($selector) || 1 === preg_match('/[{};<@\\\\]|\/\*/', $selector)) {
            throw new InvalidArgumentException('The selector of a scoped theme is a plain selector.');
        }

        return $this->rule($selector, $this->withDependents());
    }

    /**
     * @return array<string, string>
     */
    private function withDependents(): array
    {
        $declarations = $this->declarations;

        do {
            $before = \count($declarations);

            foreach ($this->sheet->names() as $name) {
                $value = (string) $this->sheet->value($name);

                if (!isset($declarations[$name]) && $this->reads($value, $declarations)) {
                    $declarations[$name] = $value;
                }
            }
        } while (\count($declarations) > $before);

        return $declarations;
    }

    /**
     * @param array<string, string> $declarations
     */
    private function reads(string $value, array $declarations): bool
    {
        preg_match_all('/var\(\s*(--[A-Za-z0-9_-]+)/', $value, $matches);

        return array_any($matches[1], static fn (string $name): bool => isset($declarations[$name]));
    }

    /**
     * @param array<string, string> $declarations
     */
    private function rule(string $selector, array $declarations): string
    {
        $lines = '';

        foreach ($declarations as $name => $value) {
            $lines .= \sprintf("    %s: %s;\n", $name, $value);
        }

        return $selector." {\n".$lines."}\n";
    }
}
