<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder;

use Phil\UxCss\Contrast\ContrastRule;
use Phil\UxCss\Exception\InvalidColor;
use Phil\UxCss\Token\TokenSheet;
use Phil\UxCss\Token\Tone;

/**
 * The pairs of a palette with enough contrast, for a designer to choose from instead of trying them one by one.
 */
final class ReadablePairs
{
    private function __construct()
    {
    }

    /**
     * The pairs among the tones of the hues named, the strongest first.
     *
     * @param non-empty-list<string> $hues    as the palette names them: `brand`, `neutral`…
     * @param float                  $minimum 4.5:1 for text; `ContrastRule::NON_TEXT` adds the pairs for large text
     *
     * @return list<ReadablePair>
     *
     * @throws InvalidColor
     */
    public static function among(TokenSheet $sheet, array $hues, float $minimum = ContrastRule::TEXT): array
    {
        $tones = array_values(array_filter($sheet->tones(), static fn (Tone $tone): bool => \in_array($tone->hue, $hues, true)));
        $pairs = [];

        foreach ($tones as $index => $tone) {
            foreach (\array_slice($tones, $index + 1) as $other) {
                $ratio = $tone->color->contrastWith($other->color);

                if ($ratio < $minimum) {
                    continue;
                }

                [$lighter, $darker] = $tone->color->relativeLuminance() >= $other->color->relativeLuminance() ? [$tone, $other] : [$other, $tone];
                $pairs[] = new ReadablePair($lighter->name(), $darker->name(), $ratio);
            }
        }

        usort($pairs, static fn (ReadablePair $a, ReadablePair $b): int => [$b->ratio, $a->lighter, $a->darker] <=> [$a->ratio, $b->lighter, $b->darker]);

        return $pairs;
    }
}
