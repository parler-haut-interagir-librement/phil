<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Web;

use Phil\ThemeBuilder\BackgroundChoice;
use Phil\ThemeBuilder\BackgroundChoices;
use Phil\ThemeBuilder\ColorInput;
use Phil\ThemeBuilder\Exception\ColorProblem;
use Phil\ThemeBuilder\Exception\InvalidColorInput;
use Phil\ThemeBuilder\Exception\UnknownRole;
use Phil\ThemeBuilder\PaletteTheme;
use Phil\ThemeBuilder\ReadablePair;
use Phil\ThemeBuilder\ReadablePairs;
use Phil\ThemeBuilder\ThemeBuilder;
use Phil\UxCss\Exception\InvalidColor;
use Phil\UxCss\Token\Scheme;
use Phil\UxCss\Token\Tone;

/**
 * The theme of a choice as the page shows it, or why there is none.
 */
final readonly class ThemePreview
{
    /** The selector of the parts of the page painted in the theme. */
    public const string SELECTOR = '.phil-theme-preview';

    /**
     * @param array<string, ColorProblem> $problems    by field, `brand` and `accent`; empty when there is a theme
     * @param list<Tone>                  $tones       the generated tones
     * @param list<BackgroundChoice>      $backgrounds
     * @param list<ReadablePair>          $pairs       the pairs of the generated tones, for text
     * @param array<string, string>       $suggestions by role whose colour does not read in the light scheme, the nearest
     *                                                 one that does
     */
    private function __construct(
        public ThemeChoice $choice,
        public ?PaletteTheme $palette,
        public array $problems = [],
        public array $tones = [],
        public array $backgrounds = [],
        public array $pairs = [],
        public array $suggestions = [],
    ) {
    }

    /**
     * @throws UnknownRole  when the sheets have no role `brand`
     * @throws InvalidColor when a token sheet holds a malformed OKLCH colour
     */
    public static function of(ThemeChoice $choice, ThemeBuilder $builder): self
    {
        $colors = array_filter(['brand' => $choice->brand, 'accent' => $choice->accent], is_string(...));
        $problems = [];

        foreach ($colors as $field => $color) {
            try {
                ColorInput::parse($color);
            } catch (InvalidColorInput $refused) {
                $problems[$field] = $refused->problem;
            }
        }

        if ([] !== $problems) {
            return new self($choice, null, $problems);
        }

        $palette = $builder->palette($choice->brand, $choice->accent, $choice->target);
        $suggestions = [];

        foreach ($colors as $role => $color) {
            // The surfaces are the same for every role, so the suggestion for `brand` holds for `accent`.
            $near = $palette->showsExactly($role, Scheme::Light) ? null : $builder->suggest($color, target: $choice->target);

            if (null !== $near) {
                $suggestions[$role] = $near;
            }
        }

        return new self(
            $choice,
            $palette,
            [],
            array_values(array_filter($palette->theme->sheet->tones(), static fn (Tone $tone): bool => isset($colors[$tone->hue]))),
            BackgroundChoices::of($palette->theme->sheet),
            ReadablePairs::among($palette->theme->sheet, array_keys($colors), $choice->target->ratio()),
            $suggestions,
        );
    }

    /**
     * The theme on the preview alone, with the backgrounds the page offers.
     */
    public function css(): string
    {
        if (!$this->palette instanceof PaletteTheme) {
            return '';
        }

        $css = $this->palette->theme->scopedCss(self::SELECTOR);

        foreach ($this->tones as $tone) {
            $css .= \sprintf("%s [data-phil-tone=\"%s\"] { background-color: var(%s); }\n", self::SELECTOR, $tone->name(), $tone->name());
        }

        foreach ($this->backgrounds as $background) {
            $css .= \sprintf("%s [data-phil-background=\"%s\"] { %s }\n", self::SELECTOR, $background->name, $background->css());
        }

        return $css;
    }
}
