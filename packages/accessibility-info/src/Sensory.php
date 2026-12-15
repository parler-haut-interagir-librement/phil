<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo;

use Phil\AccessibilityInfo\Exception\InvalidAccessibilityInfo;
use Phil\AccessibilityInfo\Internal\Text;

/**
 * What the place is like to the senses, for visitors who plan around noise, light and crowds.
 */
final readonly class Sensory
{
    public const int DESCRIPTION = 2000;

    private function __construct(
        public Noise $noise,
        public bool $flashingLights,
        public ?string $description,
    ) {
    }

    /**
     * @param bool $flashingLights strobes or flashing effects, a warning for photosensitive visitors
     *
     * @throws InvalidAccessibilityInfo when the description breaks its rule
     */
    public static function of(Noise $noise, bool $flashingLights = false, ?string $description = null): self
    {
        return new self($noise, $flashingLights, null === $description ? null : Text::block($description, 'sensory description', self::DESCRIPTION));
    }
}
