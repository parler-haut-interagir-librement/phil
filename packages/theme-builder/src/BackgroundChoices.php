<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder;

use Phil\UxCss\Color\Oklch;
use Phil\UxCss\Exception\InvalidColor;
use Phil\UxCss\Token\Scheme;
use Phil\UxCss\Token\TokenSheet;

/**
 * The backgrounds a theme names, so that an editor chooses among them rather than in every colour there is.
 */
final class BackgroundChoices
{
    private function __construct()
    {
    }

    /**
     * The two surfaces of the page, then the quiet and the loud fill of each role.
     *
     * @param string|null $text the property of one text to put on them all; each background's own when null
     *
     * @return list<BackgroundChoice>
     *
     * @throws InvalidColor
     */
    public static function of(TokenSheet $sheet, ?string $text = null): array
    {
        $candidates = [
            ['surface', '--phil-color-surface', '--phil-color-text'],
            ['surface-raised', '--phil-color-surface-raised', '--phil-color-text'],
        ];

        foreach ($sheet->roles() as $role) {
            foreach (['quiet', 'loud'] as $part) {
                $candidates[] = [$role.'-'.$part, '--phil-color-'.$role.'-fill-'.$part, '--phil-color-'.$role.'-on-'.$part];
            }
        }

        $choices = [];

        foreach ($candidates as [$name, $background, $own]) {
            $ratio = self::lowest($sheet, $text ?? $own, $background);

            if (null !== $ratio) {
                $choices[] = new BackgroundChoice($name, $background, $text ?? $own, $ratio);
            }
        }

        return $choices;
    }

    /**
     * @throws InvalidColor
     */
    private static function lowest(TokenSheet $sheet, string $text, string $background): ?float
    {
        $lowest = null;

        foreach (Scheme::cases() as $scheme) {
            $over = $sheet->resolve($text, $scheme);
            $under = $sheet->resolve($background, $scheme);

            if (!$over instanceof Oklch || !$under instanceof Oklch) {
                return null;
            }

            $ratio = $over->contrastWith($under);
            $lowest = null === $lowest ? $ratio : min($lowest, $ratio);
        }

        return $lowest;
    }
}
