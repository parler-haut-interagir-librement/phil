<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Export;

use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\JsonCanvas\Color;
use Phil\JsonCanvas\PresetColor;

/**
 * The colors an export draws with: JSON Canvas leaves its six presets to the application, so that they follow its
 * theme. The defaults are Obsidian's, on a white page.
 */
final readonly class Palette
{
    /**
     * @param array<value-of<PresetColor>, string> $presets a hex color for each preset
     * @param string                               $ink     the strokes and edges without a color
     * @param string                               $line    the outline of the cards without a color
     * @param string                               $paper   the inside of the cards
     * @param string                               $text    the writing on the cards
     *
     * @throws InvalidWhiteboard when a color is not a hex color, or a preset lacks one
     */
    public function __construct(
        public array $presets = ['1' => '#e93147', '2' => '#ec7500', '3' => '#e0ac00', '4' => '#08b94e', '5' => '#00bfbc', '6' => '#7852ee'],
        public string $ink = '#1e1e1e',
        public string $line = '#7e7e7e',
        public string $paper = '#ffffff',
        public string $text = '#222222',
    ) {
        foreach (PresetColor::cases() as $preset) {
            if (!isset($presets[$preset->value])) {
                throw InvalidWhiteboard::because(\sprintf('The palette has a color for the preset "%s".', $preset->value));
            }
        }

        foreach ([...$presets, $ink, $line, $paper, $text] as $color) {
            if (1 !== preg_match('/^#(?:[0-9a-f]{3}){1,2}$/iD', $color)) {
                throw InvalidWhiteboard::because(\sprintf('"%s" is not a hex color.', $color));
            }
        }
    }

    /**
     * The hex color to draw, the given one when the board's color is null.
     */
    public function resolve(?Color $color, string $default): string
    {
        $preset = $color?->presetColor();

        if ($preset instanceof PresetColor) {
            return $this->presets[$preset->value];
        }

        return $color->value ?? $default;
    }
}
