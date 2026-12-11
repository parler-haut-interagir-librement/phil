<?php

declare(strict_types=1);

namespace Phil\JsonCanvas;

use Phil\JsonCanvas\Exception\InvalidCanvas;
use Stringable;

/**
 * The color of a node or an edge: a preset, or a hex color. Nothing else is accepted, so that the value is safe to put
 * in a style attribute.
 */
final readonly class Color implements Stringable
{
    private function __construct(
        public string $value,
    ) {
    }

    /**
     * @throws InvalidCanvas when the value is neither a preset nor a hex color of 3 or 6 digits
     */
    public static function fromString(string $value): self
    {
        if (null === PresetColor::tryFrom($value) && 1 !== preg_match('/^#(?:[0-9a-f]{3}){1,2}$/iD', $value)) {
            throw InvalidCanvas::at('color', \sprintf('"%s" is neither a preset from "1" to "6" nor a hex color', $value));
        }

        return new self($value);
    }

    public static function preset(PresetColor $preset): self
    {
        return new self($preset->value);
    }

    public function presetColor(): ?PresetColor
    {
        return PresetColor::tryFrom($this->value);
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
